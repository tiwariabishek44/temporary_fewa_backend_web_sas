# Design — Superadmin Tenant "Menu" tab: real navbar variant preview & picker

- **Date:** 2026-06-01
- **Branch:** `feature/ui-ux-frontend-menus`
- **Surface:** Superadmin → Tenants → `{tenant}` → **Menu** tab
- **Component:** `App\Livewire\Superadmin\Tenants\TenantDetail` + `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`
- **Visual reference:** `docs/mockups/menu-preview.html`

## 1. Problem

The Menu tab lets the superadmin pick which public-navbar **layout variant** (Classic / Centered / Compact) a tenant's public site uses. Each variant is shown as a live, scaled render of the real `components.public.navigation-{slug}` partial.

The render already uses the tenant's **real** logo, org name, brand palette, contact numbers and socials (pulled inside `$tenant->run(...)`). **But the menu links are hardcoded placeholders** — `loadMenuPane()` injects a fixed list (`Home / About / News / Members / Contact`, all `href="#"`) instead of the tenant's actual navigation. So the preview lies about the one thing it exists to show: the menu.

**Root cause:** duplicated, diverged logic. `App\View\Components\Public\Navigation::render()` builds the navbar links correctly from the tenant's `cms.menu_config` (via `MenuTree`), but `TenantDetail::loadMenuPane()` reimplemented it as a stub.

## 2. Goal

Every variant card renders the tenant's **actual** public navbar — real logo (already working) **and real menu items** (labels, dropdowns, module-gating, ordering) exactly as they appear live — and the operator picks one to apply to that tenant's public site.

Per-tenant only. No bulk "apply to all tenants". No changes to the tenant-facing Menu Builder or to the public navbar partials themselves.

## 3. Core change — single source of truth for nav links

Extract the nav-link resolution out of `Public\Navigation` into a shared, unit-testable helper so the preview and the live site share one code path and can never drift again.

- **New:** `app/Support/Cms/NavLinkResolver.php`
  ```php
  final class NavLinkResolver
  {
      /**
       * Build the navbar link tree from the current tenant context's
       * cms.menu_config. Must be called inside tenant context.
       *
       * @param array<string,bool> $modules  Settings::enabledModules()
       * @return array<int,array<string,mixed>>  [{label, href, active, module, children?}]
       */
      public static function navbar(string $locale, array $modules): array;
  }
  ```
  Moves verbatim (behaviour-preserving): `resolveNavLinks / resolveNode / resolvePageNode / resolveLinkNode / resolveDropdownNode` from `Public\Navigation`, plus the `cms_pages`-disabled early return (`return []`). Reads `cms.menu_config` via `Settings::getArray()` → `MenuTree::fromConfig()` → `MenuTree::navbarNodes()`. Lives beside its sole dependency, `MenuTree`.

- **Refactor:** `Public\Navigation::render()` calls `NavLinkResolver::navbar($locale, $modules)`. **Rendered output is unchanged** — pure extraction.

- **Confirmed safe in central context:** `route('public.home')` etc. resolve fine from the superadmin (central) request (returns `http://oms.saas/...`); the existing `try/catch` in `resolvePageNode` drops any unresolvable route. Preview links are non-clickable (`pointer-events:none`), so the central host on the `href` is irrelevant. `request()->routeIs()` is `false` in superadmin context → no spurious "active" highlight.

## 4. Data change — `TenantDetail::loadMenuPane()`

Inside the existing `$tenant->run(...)` closure, replace the hardcoded `navLinks` block with:
```php
'navLinks' => NavLinkResolver::navbar($locale, Settings::enabledModules()),
```
All other payload keys (`logoUrl`, `orgName`, `paletteColors`, `topbarColor`, `contactNumbers`, `supportEmail`, `socialLinks`, `supportedLocales`, `locale`) are unchanged — they already carry real tenant data.

**Empty / disabled handling (by reuse, not special-casing):**
- No `cms.menu_config` saved → `MenuTree::fromConfig(null)` returns the default tree, then module-gating trims to the tenant's enabled modules. Previews are never blank for a normal tenant.
- `cms_pages` disabled → resolver returns `[]`; preview honestly shows the empty-nav state, matching live.

## 5. Interaction change — click to select + single Apply

Today each card is one big `wire:click="selectMenuVariant"` button that **persists immediately**. New model (from the approved mockup):

- **Selection is client-side (Alpine), instant, no DB write.** Clicking a variant card highlights it (indigo ring). Default selection on load = the tenant's currently-applied variant.
- **One single "Apply" button** in a sticky bar at the bottom of the section. It is **disabled while `selected === current`**, enabled once a different style is selected. Clicking it persists via Livewire.
- A small **"Current"** marker sits next to the name of the variant that is currently applied; after Apply it moves to the new variant and the button disables again.

Livewire surface (minimal-churn, no rename):
- Keep `public string $menuVariant` = the **applied** variant (loaded from `theme.navbar_variant`).
- Keep the existing `selectMenuVariant(string $slug)` as the **persist** action — unchanged body (validate against `config('menu_variants')`, write `ThemeSetting theme.navbar_variant` inside `$tenant->run`, `Theme::clear()`, set `$menuVariant`, flash). It already no-ops on an unknown slug; applying the current slug is harmless.
- **Highlight is Alpine-only**, no Livewire round-trip per click: the section wrapper holds `x-data="{ selected: @js($menuVariant) }"`; each card sets `selected` on click and binds the ring class off it.
- The single **Apply** button bridges Alpine → Livewire: `x-on:click="$wire.selectMenuVariant(selected)"`, `x-bind:disabled="selected === @js($menuVariant)"`. After the round-trip Livewire re-renders with the new `$menuVariant`, so `@js($menuVariant)` in the re-mounted `x-data` reflects the applied value and the button re-disables. ("Current" marker is driven server-side off `$menuVariant`.)

## 6. Card UI — stacked, name-separated, no chrome

Per the approved mockup (`docs/mockups/menu-preview.html`):
- One card per variant, full-width, vertically stacked (full width keeps wide navbars legible).
- **Variant name as a separator header above each preview**; **no description subtext**.
- **No browser frame / URL bar** — a clean bordered preview of the navbar render.
- Selected card → indigo ring (`brand-primary`); applied card → small green "Current" marker by its name.
- Superadmin dark chrome (gray-900/950 + indigo accent); the scaled-render mechanics in `components/superadmin/menu-variant-preview.blade.php` (1440px → `--mv-scale`, palette CSS vars, sticky/fixed neutralised, mobile drawer hidden, `pointer-events:none`) are retained as-is.

> The preview is a faithful render of the existing variant partials. Long menus render exactly as the live navbar renders them — this design adds **no** new overflow/`More` behaviour to the public navbar (the mockup's `▾More` was illustrative only).

## 7. Testing

- **Unit — `tests/Unit/Support/Cms/NavLinkResolverTest.php`** (high-value gate; now possible because the logic is no longer trapped in a view component): feed representative `cms.menu_config` and assert resolved `navLinks` — visible/hidden filtering, module-gated page dropped when its module is off, a dropdown collapsing to `null` when it has no visible children, label localisation (`en`/`ne`).
- **Regression:** assert `Public\Navigation` output/links are unchanged after the extraction.
- Full tenant-context Livewire tests for `TenantDetail` are flaky locally (known in this repo) — the resolver unit test is the primary correctness gate; the Livewire wiring is a one-line delegation.

## 8. Files touched

| File | Change |
|---|---|
| `app/Support/Cms/NavLinkResolver.php` | **new** — shared navbar link builder (extracted) |
| `app/View/Components/Public/Navigation.php` | refactor to delegate to resolver (no output change) |
| `app/Livewire/Superadmin/Tenants/TenantDetail.php` | real `navLinks` in `loadMenuPane()` (1 line); `selectMenuVariant` kept as-is |
| `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` | Menu section: name separators, no subtext, Alpine select, single Apply bar |
| `resources/views/components/superadmin/menu-variant-preview.blade.php` | drop browser chrome; keep scaling mechanics |
| `tests/Unit/Support/Cms/NavLinkResolverTest.php` | **new** — resolver tests |

## 9. Out of scope

Bulk apply across tenants; tenant-facing Menu Builder; footer-menu preview; the `mobile-bottom-nav` variant (not in `config/menu_variants.php`); any new overflow behaviour on the public navbar.
