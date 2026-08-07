# Per-Section, Per-Page Theme Customization — Design

**Date:** 2026-05-21
**Branch:** `feature/theme-customizations`
**Status:** Approved scope (brainstorming), ready for implementation planning

## Problem

Public pages (starting with home) have no per-section configuration. A tenant cannot
hide a section, reorder sections, or choose a layout variant. The home page is composed by
`HomePageRepository::resolve()` into content keys and rendered as a monolithic
`resources/views/public/home.blade.php`. The only variant precedent is
`theme.navbar_variant` (classic/centered/compact) consumed by `App\View\Components\Public\Navigation`.

## Vision (two levels)

1. **Theme presets (whole-site):** 5–6 cohesive, professionally-designed "looks" a tenant can pick.
2. **Per-section variants:** every section of a page can have its layout variant chosen per tenant.
3. **Control center:** managed from **superadmin → tenant detail**. The existing tenant-admin
   theme + color picker is **removed**; superadmin becomes the sole editor.

A theme preset is just a *named bundle* of per-section variant choices + a palette. Both levels
ride the same per-section engine — so the engine is the foundation everything else consumes.

## Storage (per-tenant, tenant DB)

- Key `theme.sections.home` stored as `AppSetting` JSON `value_json`, read via `Settings::getArray()`,
  written via `AppSetting::updateValue(...)` + `Settings::flushCache()` (identical to `cms.menu_config`
  in `App\Livewire\Admin\Cms\MenuBuilder`).
- Schema — an array of overlays:
  ```json
  [
    { "key": "banner", "visible": true, "order": 0, "variant": "default" },
    { "key": "welcome", "visible": true, "order": 1, "variant": "default" }
  ]
  ```
- Superadmin edits a tenant's config by entering tenant context (`$tenant->run(...)`, stancl/tenancy).
  The public read path is unchanged — it already reads tenant-local settings.

## Canonical section model — home

Code-defined manifest `config/home_sections.php` (mirrors the `config/modules.php` pattern). The first
variant slug per section is always `default` and renders byte-for-byte today's markup.

| # | key | today | variants (initial) |
|---|-----|-------|--------------------|
| 1 | `banner` | hero image | default, split, overlay-card |
| 2 | `welcome` | hardcoded "Welcome to…" card (promoted to a section) | default, centered, banner-strip |
| 3 | `who_we_are` | title + description | default, image-left, image-right, text-only |
| 4 | `vision` | vision/mission/objectives | default, cards, stacked |
| 5 | `president` | message + photo | default, photo-right, quote |
| 6 | `news_grid` | News/Notices/Downloads/Events 4-card grid | default, two-column, list |
| 7 | `associates` | logos | default, marquee, compact-grid |
| 8 | `mobile_app` | app CTA (existing `is_active` superseded by section visibility) | default, image-left, minimal |
| 9 | `stats` | "Key Numbers" rings | default, bar, plain |

Variant slugs are indicative; final set fixed during Wave 1 authoring.

## The resolver — `App\Support\Theme\PageSectionLayout`

Pure function: **canonical defaults ⊕ stored overlay → ordered, visible, variant-tagged list.**

```
PageSectionLayout::resolve(string $page): array
// → [ ['key' => 'banner', 'variant' => 'default'], ... ] in render order, hidden removed
```

Invariants:
- **Default preservation:** no stored config ⇒ canonical list, canonical order, all visible, all
  `variant: default`. Renders exactly as today.
- **Partial overlay:** stored entries override matching canonical keys; missing keys fall back to
  canonical defaults; unknown keys are ignored. (A section added later cannot be suppressed by stale config.)
- **Variant coercion:** a variant not in the section's manifest allow-list is coerced to `default`
  (mirrors `Navigation::resolveVariant`).
- Parameterized by `$page` so `home`, `about`, … share one engine.

## Blade refactor

- Extract each section's markup into `resources/views/public/home/sections/{key}/{variant}.blade.php`.
- `default.blade.php` for each section is the current markup verbatim (guarantees no-config-unchanged).
- `home.blade.php` becomes a thin loop:
  ```blade
  @foreach ($sections as $section)
      @include("public.home.sections.{$section['key']}.{$section['variant']}")
  @endforeach
  ```
- `PublicHomeController` asks the resolver for `$sections`, passes existing data
  (`$home`, `$latestNotices`, `$latestDownloads`, `$upcomingEvents`, `$locale`) through unchanged.

## Theme presets — `config/theme_presets.php`

```php
'aurora' => [
    'label'   => 'Aurora',
    'palette' => 'aurora',           // reuses ColorPalette slugs
    'sections' => [
        'home' => [ ['key'=>'banner','variant'=>'overlay-card','visible'=>true,'order'=>0], /* … */ ],
    ],
],
```
Applying a preset writes its palette + sections arrays into tenant settings and flushes caches.
A preset is a starting point; individual section variants remain overridable afterward.

## Superadmin control (cross-DB)

- New "Theme & Sections" tab on the superadmin tenant-detail screen.
- All reads/writes wrapped in `$tenant->run(fn () => …)`.
- Controls: (1) preset picker (one-click apply), (2) per-section visible/order/variant editor
  (MenuBuilder-style move up/down + variant dropdown, no drag-drop JS), (3) palette + color picker
  (moved here from tenant-admin).
- Tenant-admin `ThemeSettingsForm` is **removed**.

## Generalization

Other pages add a top-level key to `config/home_sections.php` (or a sibling page manifest) and a
matching `resources/views/public/{page}/sections/...` tree. AboutPage/ContactPage are monolithic
single-record models, so their initial sections are coarse (hero/body/etc.). Engine is page-agnostic.

## Execution plan (waves)

- **Wave 0 (sequential):** manifest + `PageSectionLayout` resolver + blade refactor into `default`
  partials + controller wiring + tests. **Checkpoint for review before Wave 1.**
- **Wave 1 (parallel subagents, one per section):** author non-default variant partials. Files are
  non-overlapping. Each agent: theme tokens only, no `dark:`, sharp edges, respect the data contract,
  do not touch the engine or other sections.
- **Wave 2 (sequential):** author 5–6 presets referencing existing variant slugs; verify rendering.
- **Wave 3 (sequential):** superadmin tenants-tab control + remove tenant-admin picker (cross-DB writes).
- **Wave 4 (sequential):** generalize to about/contact.

Each wave is its own commit(s) on `feature/theme-customizations`, explicit paths, branch-verified.

## Testing strategy (TDD)

Wave 0 acceptance:
1. `PageSectionLayout::resolve('home')` with no config → canonical order, all visible, all `default`.
2. Rendered home view with no config contains the same section markers, in the same order, as today.
3. Config that hides `vision`, reorders `president` before `who_we_are`, sets `associates` variant →
   resolver output reflects order/visibility/variant **and** rendered view reflects all three.
4. Invalid variant coerces to `default`; unknown stored keys ignored; missing keys fall back to canonical.

## Standards

- Per-tenant config; respect tenant context.
- Tenant/admin Blade: theme tokens only (`text-text`, `text-text-muted`, `border-border`,
  `bg-brand-primary`), sharp edges, no `dark:` variants, no raw Tailwind colors.
- Settings: read `Settings::get/getArray`; write `AppSetting::updateValue` + `Settings::flushCache()`.
- `SESSION_DOMAIN` null. Git: explicit paths, branch verified in the commit command.
- The Settings cross-tenant cache leak is being fixed on `fix/issues`; here we only call
  `Settings::flushCache()` on save — we do not touch the cache implementation.
