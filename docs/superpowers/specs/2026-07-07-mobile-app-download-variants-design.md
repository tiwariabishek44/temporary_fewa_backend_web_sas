# Download-app section — new design variants + store-link wiring

**Date:** 2026-07-07
**Branch:** `worktree-feature+mobile-app-download-variants`
**Section:** `mobile_app` (home page)

## Goal

Add six new **per-tenant selectable layout variants** for the home page's "Download our
mobile app" (`mobile_app`) section, mirroring the existing banner/welcome variant system.
While in the section, wire real per-tenant **App Store / Play Store / APK** links (replacing
a hard-coded staging APK URL) and add a **second phone image** so the dual-phone layout can
show two real screenshots.

## Non-negotiable constraints (from the user)

1. **Tenant-themed colors, never hard-coded.** Every variant renders in the *tenant's own*
   brand palette. Use the existing CSS tokens only: `text-text`, `text-text-muted`,
   `bg-brand-primary`/`text-brand-primary`, `border-border`, `ring-border`, and gradients via
   `linear-gradient(var(--color-brand-primary), var(--color-brand-secondary))` (or the
   compiled `hero-gradient hero-pattern` classes). **No literal hex** in any partial. The
   `<x-public.section-scope>` wrapper already injects per-tenant + per-section color overrides.
2. **Content is admin-controlled.** The phone image, heading, subtitle, links etc. all come
   from the tenant CMS (`HomePageEditor`). The device shown in the superadmin variant preview
   is only an illustrative placeholder.
3. **Additive.** Keep the existing `default`, `image-left`, `minimal` variants working.

## Existing architecture (already in place — do not rebuild)

- Registry: `config/home_sections.php` → `mobile_app` variant allow-list.
- Public switch: `resources/views/public/home.blade.php` dynamic
  `@include("public.home.sections.{$key}.{$variant}")`.
- Resolver/guard: `app/Support/Theme/PageSectionLayout.php` (`merge()` coerces unknown
  variant → default). Superadmin picker: `app/Livewire/Superadmin/Tenants/TenantDetail.php`
  + view; picks up new slugs automatically.
- Data contract `$home['mobile_app']`: `app/Support/Content/HomePageRepository.php` from the
  `HomePage` model (`mobile_app_*` columns).
- Content editor: `app/Livewire/Admin/Cms/HomePageEditor.php` + its blade.
- Preview thumbnails: `App\Support\Theme\VariantPreview` →
  `public/images/theme-previews/sections/home/mobile_app/<slug>.png` (CSS skeleton fallback).

## Data-model changes (tenant migration)

New nullable columns on `home_pages` (tenant connection):

| Column | Purpose |
|---|---|
| `mobile_app_image_2_path` | Second screenshot (dual-phone variant) |
| `mobile_app_image_2_alt_en` / `_ne` | Alt text for second screenshot |
| `mobile_app_apk_url` | Direct APK download link (replaces hard-coded staging URL) |

Already-migrated but **currently unwired** — wire them now, no new migration needed:
`mobile_app_ios_url`, `mobile_app_android_url`.

- `HomePage`: add all of the above to `$fillable` (+ any casts).
- `HomePageRepository::resolve()`: expose new keys on `$home['mobile_app']`:
  `image_2_url` (via `MediaResolver::url`), `image_2_alt`, `ios_url`, `android_url`, `apk_url`.
  Keep existing keys.

## Store-badges component (single source of truth for download buttons)

Create `resources/views/components/public/store-badges.blade.php`:

- Props: `:ios`, `:android`, `:apk`, `:ctaUrl`, `:ctaLabel`, `tone` (`dark` default / `light`
  for use on the gradient panel).
- Renders **only** the buttons whose URL is non-empty: App Store badge (`ios`), Google Play
  badge (`android`), and a "Download APK" ghost button (`apk`). Optional primary CTA
  (`ctaUrl`/`ctaLabel`) preserved for backward-compat with `default`/`image-left`.
- Badges are styled buttons (dark pill + Apple/Play glyph + two-line label) built from the
  same SVG/markup, tenant-token aware. `tone="light"` inverts for dark/gradient backgrounds.
- **Refactor the existing `default`, `image-left`, `minimal` partials to use this component**,
  deleting the hard-coded `https://fewaweb.com/downloads/app-staging-release.apk` URL from all
  three (the APK button now only shows when the tenant set `apk_url`).

## New variants (each: `resources/views/public/home/sections/mobile_app/<slug>.blade.php`)

All read the shared `$mobileApp = $home['mobile_app']` contract, gate on `is_active`, use the
`<x-public.store-badges>` component, and use tenant tokens only. Bullets from existing
`home.mobile_app.features.*` i18n keys.

1. **`showcase`** — content + store badges left; single phone image right, floating with a
   soft `--color-brand-primary` radial glow + drop shadow, slight tilt. White/surface bg.
2. **`gradient-panel`** — full-bleed `hero-gradient hero-pattern` band (tenant gradient),
   light text, `tone="light"` badges, phone right. Boldest.
3. **`boxed-card`** — a single contained `rounded-3xl border border-border bg-surface shadow`
   card on a tinted (`bg-surface`-muted) section; content left, phone right.
4. **`spotlight`** — centered eyebrow/heading/subtitle + centered badges, one centered phone
   beneath with a soft glow. Symmetric.
5. **`dual-phone`** — two overlapping phone images (`image_url` + `image_2_url`; if the second
   is empty, gracefully fall back to a single phone). Content + badges beside them.
6. **`feature-grid`** — the three benefits rendered as icon cards (icon tile + title + small
   text) instead of a checklist; phone right.

All must be responsive (mobile: single column, phone hidden or compact per existing
convention) and have no Alpine.js (public pages are Alpine-free; static server-render only).

## Registry + i18n

- `config/home_sections.php`: append the six slugs to `mobile_app` (after `minimal`).
- `lang/en/home.php` + `lang/ne/home.php`: add any new strings used (e.g. feature-card
  titles for `feature-grid`, an eyebrow like `home.mobile_app.eyebrow`). Store-badge brand
  labels ("App Store", "Google Play") stay literal (brand names, not translated).

## CMS editor changes (`HomePageEditor`)

Add to the `mobile_app` tab + validation + save:
- second image upload (`mobileAppImage2Upload`) → `mobile_app_image_2_path` (+ alt fields),
- `mobile_app_ios_url`, `mobile_app_android_url`, `mobile_app_apk_url` text inputs
  (`nullable|url|max:500`).
Follow the existing field/validation/persist pattern for `mobile_app_*` exactly. Tenant-admin
design tokens (sharp edges, `text-text` etc.) per repo convention.

## Tests

- Feature/smoke: each `mobile_app` variant renders without error given active content
  (loop the slugs, assert 200 / no exception, assert heading present).
- `store-badges` component: renders App Store button only when `ios` set, Play only when
  `android` set, APK only when `apk` set; hidden when all empty.
- Repository: new keys present on `$home['mobile_app']`.
- Editor: saving the new fields persists them (Livewire test, following existing HomePageEditor
  tests).
- Keep the existing suite green. Use the isolated worktree test DB, never `migrate:fresh`
  against shared central.

## Out of scope

- Redesigning the existing three variants (only refactor their download buttons to the
  component).
- Superadmin picker code (auto-discovers new slugs).
- Mobile app changes.

## Verification & rollout

1. `vendor/bin/pint` clean; `php artisan test` green (new + existing).
2. Render each variant with representative data + compiled CSS; screenshot desktop + mobile.
   Reuse screenshots as superadmin preview PNGs (downscaled) under
   `public/images/theme-previews/sections/home/mobile_app/<slug>.png`.
3. Adversarial diff review.
4. Present screenshots → **deploy gate: explicit user approval before merge/deploy**.
5. After merge: ff-sync `production→main`, deploy, verify, clean worktree.
