# Mobile Admin Conversion Playbook

Convert each tenant-admin page to the **mobile house style** (D5 iOS-grouped layout on a warm-cream surface, theme-driven accent). The desktop view (≥768px / `md:`) MUST be left visually identical — this is a **mobile-only** (`<768px`) redesign.

Reference implementation (study these first):
- `resources/views/livewire/admin/membership/membership-page.blade.php` (mobile header + segmented tabs + card chrome made `md:`-only)
- `resources/views/livewire/admin/membership/member-table.blade.php` (mobile grouped list + desktop table wrapped `hidden md:block`)

## The house-style component kit (already built)
- `<x-admin.mobile.header :title="..." :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')"> …segmented tabs… </x-admin.mobile.header>` — renders inside its own `md:hidden`. Big title + breadcrumb + slot.
- `<x-admin.mobile.segmented> <button class="am-seg__btn am-seg__btn--active" wire:click="...">Tab</button> … </x-admin.mobile.segmented>` — pill tab bar. Keep labels SHORT (≤10 chars) so 3-4 fit.
- `<x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" />` — search pill; forwards wire:model to the input.
- `<x-admin.mobile.list> …rows… </x-admin.mobile.list>` — white grouped inset card.
- `<x-admin.mobile.list-row :href="..." :title="..." :subtitle="..." :avatar-url="... ?: null" :status="success|warning|danger|info|muted" :status-label="..." />` — one row. Omit `:href` for non-clickable. Derives avatar initials+colour from title automatically. Put a custom trailing control in the slot to override the status pill.
- `<x-admin.mobile.fab :href="route('...create')" icon="plus" :label="__('Create')" class="md:hidden" />` — floating create button (only where a create action exists).
- Caption line: `<div class="am-caption">{{ $items->total() }} items</div>` (counts).
- Empty: a `<div class="am-empty"><i class="ph ph-… text-3xl"></i><p class="text-sm">…</p></div>` inside `<x-admin.mobile.list>`.

## Status variant mapping (status string → variant)
- active / approved / published / paid / completed / open → `success`
- pending / review / scheduled / draft / partial → `info` (theme colour) or `warning` for "needs attention"
- expired / overdue / rejected / failed / suspended / closed → `danger` (suspended = `warning` is also fine)
- inactive / archived / unknown → `muted`
Use the page's existing status labels (the human strings already in the table) for `:status-label`.

## Conversion steps for a LIST/TABLE page (`*-table.blade.php`)
1. Find the existing toolbar/filters/`<table class="admin-table--cards">` block. Wrap ALL of it (toolbar + filters + table) in a single `<div class="hidden md:block"> … </div>`. Make sure the wrapper closes BEFORE any shared footer (wire:loading indicator, pagination summary, modals) so those stay visible on mobile too.
2. At the very top of the component root, add a `<div class="md:hidden"> … </div>` containing:
   - `<x-admin.mobile.search wire:model...="search" />` if the component has a `search` property (most do). `mb-3`.
   - `<div class="am-caption">…count…</div>` (use `$paginator->total()` if paginated).
   - `@if ($items->isNotEmpty()) <x-admin.mobile.list> @foreach(...) <x-admin.mobile.list-row .../> @endforeach </x-admin.mobile.list> @else …empty… @endif`
3. Map each row from the inventory's "Key Fields": title = the primary name; subtitle = secondary identifier(s) joined with ` · `; status = a variant + the existing label. Provide `:href` to the row's show/edit/manage route if one exists.
4. Reuse the component's EXISTING `@php` row computations where possible (don't recompute differently from desktop). If you add `@php` in the mobile loop, prefix variables uniquely (e.g. `$mFoo`) to avoid clashing with the desktop loop's variables.

## Conversion steps for a HUB / tabbed page (`*-page.blade.php`)
1. Add `<x-admin.mobile.header :title="$contextualTitle" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">` with a `<x-admin.mobile.segmented>` of the tabs (wire:click or links) inside.
2. Make the existing desktop tab/header row `hidden md:flex` (or `hidden md:block`).
3. Make the outer card chrome `md:`-only: `class="md:border md:border-border md:bg-white md:shadow-sm"` (so mobile shows content directly on the cream surface).
4. Add a `<x-admin.mobile.fab>` (md:hidden) for the active tab's create action when one exists.
5. Hide any pure-desktop dividers with `hidden md:block`.

## Hard rules
- DO NOT change desktop markup/behaviour. Only ADD `md:hidden` blocks and ADD `hidden md:`/`md:` prefixes to existing wrappers.
- DO NOT edit the Livewire PHP class logic (properties/methods) unless a needed accessor is genuinely missing — if so, note it; don't guess.
- Keep `wire:model` / `wire:click` names EXACTLY as the desktop uses them.
- Bilingual: use the same `name_en/name_ne` or `__()` calls the desktop uses.
- Do NOT run `npm run build` or artisan — the orchestrator builds + browser-tests.
- Keep Blade balanced — every added `<div>` closed; count them.
- Leave a one-line Blade comment marking the mobile block: `{{-- MOBILE (md:hidden): house style --}}`.

## Definition of done (per page)
- Mobile (`<768px`) shows: header/search + grouped list (or section content) on cream; FAB where applicable.
- Desktop (`md:`+) renders exactly as before.
- Blade balanced; no PHP edits (or noted); wire bindings preserved.
- Report: list of files changed + any page you could NOT safely convert (with reason) for the orchestrator to handle.

---

## Addendum: non-list page types (Wave 3)

### FORM pages (`*-form.blade.php`, settings, editors)
Forms are already vertical field stacks; keep changes light and SAFE:
1. If the page has a desktop title/header bar, add a `md:hidden` mobile header above it via `<x-admin.mobile.header :title="…" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />` (no segmented slot) and make the desktop header `hidden md:flex`/`hidden md:block`. If the page has no obvious title, skip the header.
2. Make any FIXED-WIDTH wrapper (`max-w-…`, fixed card) full-width on mobile: e.g. `class="md:max-w-3xl"` (drop the cap below md). Section cards (`x-admin.section-block`) already stack — leave them.
3. Ensure the primary Save/Submit action is reachable on mobile: if there's a desktop-only action row, make sure a mobile equivalent shows (it usually already does — only fix if it's `hidden` on mobile).
4. DO NOT restructure form fields. The warm cream surface is already global. Keep it minimal.

### DASHBOARD/stats pages (`*-dashboard.blade.php`, reports)
1. Add a `md:hidden` mobile header (title + Home eyebrow).
2. Ensure stat-card grids stack on mobile (`grid-cols-1 md:grid-cols-…` if they're currently fixed multi-col). White stat cards read fine on cream.
3. Charts: leave as-is (ensure container is `w-full`).

### DETAIL pages (`*-detail.blade.php`, `*-show.blade.php`, `request-detail`)
1. Add a `md:hidden` mobile header: eyebrow back-link, big title = the record's primary identifier, subtitle = secondary.
2. Make the desktop header `hidden md:block`; make detail `<dl>`/info grids `grid-cols-1 md:grid-cols-2`.
3. Keep all sections; just ensure they're full-width and readable on cream. Wide data tables inside detail: wrap in `overflow-x-auto`.

Same hard rules apply: mobile-only, desktop untouched, no PHP edits, Blade balanced, no npm/artisan.
