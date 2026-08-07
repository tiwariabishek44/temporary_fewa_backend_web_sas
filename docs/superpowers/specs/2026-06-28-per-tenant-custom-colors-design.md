# Per-Tenant Custom Colors — Design Spec

**Date:** 2026-06-28
**Owner:** Superadmin (central panel), per tenant
**Surface:** Web (public website) only. Mobile apps unchanged.
**Status:** Approved design → ready for implementation plan.

---

## 1. Goal

Evolve the tenant color system from "pick 1 of 13 code-defined palettes" into a richer,
superadmin-controlled, **per-tenant** color builder on a **dedicated Colors page** (separate from
the existing Theme controls), supporting:

1. **Custom full palette** — free-form hex color-picker for every theme token, stored per tenant.
2. **Preset-then-customize** — seed from one of the 13 presets, then override individual tokens.
3. **Per-section color overrides** — each home/about/contact section can override palette colors
   for just that section.
4. **Multiple color variants per section** — each section offers several named colored treatments
   (schemes) to choose from, in addition to free custom overrides.

All four are delivered by **one mechanism** (a CSS-custom-property cascade) and require **no schema
migration** and **no API changes**.

### Out of scope (this spec)

- Mobile/Flutter consumption of custom colors (NCDA & others keep baked `app_colors.dart`). The
  `Theme::colors()` change is forward-compatible: if `/api/v1/meta/theme` is later routed, mobile
  would receive merged colors for free.
- A reusable, named **custom-palette library** shared across tenants (the "Approach B" dedicated
  `tenant_color_palettes` table). Can be layered on later without reworking this design.
- Editing the fixed status colors (`success`/`warning`/`danger`) — kept constant for accessibility.

---

## 2. Current state (grounded)

- **Palette definition:** `app/Support/Theme/ColorPalette.php` — `PALETTES` const, 13 palettes, each
  with 10 tokens: `primary, secondary, accent, text, text_muted, background, surface, border,
  topbar_background, footer_background`. Fixed `STATUS_COLORS` = `success/warning/danger`.
  `ColorPalette::colors($slug)` = palette tokens (minus `label`) + status colors.
- **Selection storage:** `theme_settings.theme.palette` (`value_string`) holds the slug.
  `theme_settings` columns: `key, value_string, value_json, value_bool, value_int, updated_by`.
- **Resolve:** `Theme::colors()` → `ColorPalette::colors(Theme::selectedPalette())`
  (`app/Support/Theme/Theme.php:137`). `Theme::selectedPalette()` reads `theme.palette`.
- **Cache read quirk:** `Theme::all()` (Theme.php:70-85) selects **only** `value_string` + `value_bool`
  and coalesces `value_string ?? value_bool`. `value_json` is **not** currently readable via
  `Theme::get()`. (This spec extends that select.)
- **Web apply:** `app/Http/Middleware/InjectThemeVariables.php` injects, on every tenant HTML
  response, `<style id="theme-variables">:root{--color-<key>: <hex>;}</style>` for each entry of
  `Theme::colors()`. `resources/css/app.css @theme` maps Tailwind tokens to those vars
  (`--color-brand-primary: var(--color-primary)`, `--color-text: var(--color-text)`,
  `--color-text-muted: var(--color-text_muted)` — note underscore preserved, etc.).
- **Sections:** `config/home_sections.php` declares `page → section key → allowed layout variants`.
  Per-tenant overlay at `app_settings.theme.sections.{page}` (`value_json`, via the `Settings`
  helper). `PageSectionLayout::resolve($page)` returns `[{key, variant}]` for visible sections in
  order; `editorRows()` returns the full editor row set. Overlay entries today carry
  `{key, variant, visible, order}`.
- **Render loop:** `resources/views/public/home.blade.php:6-7`:
  ```blade
  @foreach ($sections as $section)
      @include("public.home.sections.{$section['key']}.{$section['variant']}")
  @endforeach
  ```
  Same pattern for `about.blade.php` (controller `PublicAboutController:21`,
  `PublicHomeController:90`). `contact` has minimal/no variant sections.
- **Who edits today:** Superadmin `App\Livewire\Superadmin\Tenants\TenantDetail` (~1.3k lines)
  edits palette/sections/navbar/logo inside `$tenant->run()`. Tenant admin
  `App\Livewire\Admin\Settings\ThemeSettingsForm` is **read-only** for palette/sections.

---

## 3. Data model (the only new state)

Three resolution layers, **base preset → tenant overrides → per-section overrides**, all in the
**tenant DB** (no migration — columns already exist):

### 3a. Tenant-global overrides — NEW

- **Key:** `theme.color_overrides`
- **Store:** `theme_settings.value_json`
- **Shape:** partial map `{ <token>: "#RRGGBB" }`, only the tokens the superadmin changed.
  Empty/absent ⇒ pure preset (current behavior).
- **Tokens allowed:** the 10 editable palette tokens (status colors excluded).

To make this readable, **extend `Theme::all()`** to also select `value_json` and coalesce it last:
```php
->select(['key', 'value_string', 'value_bool', 'value_json'])
// ...
=> [$setting->key => $setting->value_string ?? $setting->value_bool ?? $setting->value_json]
```
Safe because each row populates exactly one value column. (`value_bool=false` stays `false`; a
JSON-only row returns its array.)

### 3b. Per-section overrides — extend existing sections JSON

Each entry in `app_settings.theme.sections.{page}` gains two optional keys:

```jsonc
{
  "key": "banner",
  "variant": "overlay-card",
  "visible": true,
  "order": 0,
  "color_scheme": "custom",          // NEW: inherit|brand|inverted|surface|accent|custom (default: inherit)
  "colors": { "background": "#0F172A", "text": "#FFFFFF" }  // NEW: used only when color_scheme = "custom"
}
```

Absent `color_scheme` ⇒ `"inherit"` (fully backward-compatible with existing overlays).

### 3c. Named per-section schemes — NEW config

`config/section_color_schemes.php` defines the "multiple variants per section." Each scheme is a
**palette-relative recipe**: token → either a literal hex, or `@<globalToken>` reference resolved
against the tenant's merged global colors. This makes schemes adapt to each tenant's palette.

```php
return [
    'inherit'  => [],                                  // no override — use global palette
    'brand'    => ['background' => '@primary', 'surface' => '@primary',
                   'text' => '#FFFFFF', 'text_muted' => '#E5E7EB'],
    'inverted' => ['background' => '@footer_background', 'surface' => '@footer_background',
                   'text' => '#FFFFFF', 'text_muted' => '#CBD5E1'],
    'surface'  => ['background' => '@surface', 'surface' => '@background'],
    'accent'   => ['background' => '@accent', 'surface' => '@accent', 'text' => '#FFFFFF'],
    // 'custom' is not a recipe — it reads the entry's explicit `colors` map.
];
```

Extensible exactly like `theme_presets.php` / `home_sections.php` — add a scheme here, it appears in
the picker.

---

## 4. Resolve flow (Theme support layer)

### 4a. Global colors (one-line behavior change)

```php
// Theme::colors()
public static function colors(): array
{
    $base = ColorPalette::colors(self::selectedPalette());
    $overrides = self::sanitizeOverrides(self::get('theme.color_overrides', []));
    return array_merge($base, $overrides);   // overrides win; status colors remain from $base
}
```
`sanitizeOverrides()` keeps only allowed tokens with valid hex (defense in depth — invalid values
are dropped, never rendered).

### 4b. Per-section colors (new resolver)

`PageSectionLayout::resolve($page)` returns each visible section as
`['key' => ..., 'variant' => ..., 'colors' => [<token> => '#hex', ...]]` where `colors` is the
**resolved** override map for that section (empty for `inherit`):

```
scheme = entry.color_scheme ?? 'inherit'
if scheme == 'custom':   colors = sanitize(entry.colors)
elif scheme == 'inherit': colors = []
else:                    colors = expandRecipe(config('section_color_schemes')[scheme], globalColors)
```
`expandRecipe()` replaces `@token` with the resolved global token value (`Theme::colors()`), passes
literals through, and sanitizes. Unknown scheme ⇒ `inherit`.

`editorRows()` additionally returns `color_scheme`, the section's `colors`, and the list of available
schemes, so the superadmin editor can render the dropdown + custom pickers.

---

## 5. Web apply (the cascade)

### 5a. Global — no structural change

`InjectThemeVariables` already emits `Theme::colors()` into `:root`. Because `colors()` now returns
the merged map, custom colors flow through automatically.

### 5b. Per-section — wrap each include (handles `@theme` indirection)

The middleware injects **raw** palette vars (`--color-primary`, `--color-surface`, `--color-text_muted`,
…) into `:root`; `resources/css/app.css @theme` (lines 50-62) then derives the **consumed** Tailwind
tokens from them at `:root`:

```css
--color-brand-primary:     var(--color-primary);
--color-brand-primary-600: color-mix(in srgb, var(--color-primary) 80%, black);
--color-brand-secondary:   var(--color-secondary);
--color-brand-accent:      var(--color-accent);
--color-surface-alt:       var(--color-background);
--color-surface-footer:    color-mix(in srgb, var(--color-text) 95%, black);
--color-text-muted:        var(--color-text_muted);
/* same-name passthroughs: --color-surface, --color-border, --color-text */
```

Section partials consume a **mix** of raw names (`var(--color-primary)`, `var(--color-text_muted)`)
and derived tokens (`var(--color-brand-primary)`, `var(--color-text-muted)`).

> ⚠️ **CSS gotcha (load-bearing):** a derived token declared at `:root`
> (`--color-brand-primary: var(--color-primary)`) is **computed at `:root` and inherited as a concrete
> value**. Redeclaring only `--color-primary` on a descendant does **not** re-resolve it. So the
> section wrapper must redeclare the **renamed/derived tokens too**, so they recompute against the
> override. (Global custom-palette is unaffected — it all happens at `:root`.)

**Solution** — Blade component `resources/views/components/public/section-scope.blade.php`. When a
section has overrides it emits, **inline on the wrapper**: (1) the overridden raw tokens as concrete
hex, then (2) the **renamed/derived** alias lines verbatim from `@theme`. Because the alias lines are
now *declared on the wrapper element*, their `var(--color-primary)` resolves against the wrapper's
overridden raw vars and cascades into the subtree. Same-name tokens (`surface`/`border`/`text`) are
covered by the raw loop, so they are **not** re-aliased (a self-referential `--color-surface:
var(--color-surface)` would be a cycle → invalid).

```blade
@props(['colors' => []]) {{-- raw token map, e.g. ['primary'=>'#0F172A','text'=>'#FFFFFF'] --}}
@if (!empty($colors))
    <div style="@foreach ($colors as $t => $hex)--color-{{ $t }}:{{ $hex }};@endforeach
        --color-brand-primary:var(--color-primary);
        --color-brand-primary-600:color-mix(in srgb,var(--color-primary) 80%,black);
        --color-brand-secondary:var(--color-secondary);
        --color-brand-accent:var(--color-accent);
        --color-surface-alt:var(--color-background);
        --color-surface-footer:color-mix(in srgb,var(--color-text) 95%,black);
        --color-text-muted:var(--color-text_muted);">{{ $slot }}</div>
@else
    {{ $slot }}
@endif
```

Render loops (`home.blade.php`, `about.blade.php`) wrap each include:
```blade
@foreach ($sections as $section)
    <x-public.section-scope :colors="$section['colors'] ?? []">
        @include("public.home.sections.{$section['key']}.{$section['variant']}")
    </x-public.section-scope>
@endforeach
```

Section partials are **unchanged** (no new classes). The alias block mirrors `@theme` and must stay in
sync — a smoke test (below) asserts a section override actually changes a `brand-primary`-consuming
element, catching drift. (If keeping the block in sync ever feels fragile, the cleaner follow-up is a
single `Theme::cssVariables($colors)` helper shared by both the middleware and this wrapper; deferred
to avoid destabilizing the working global path.)

---

## 6. Superadmin "Colors" page (UX)

A **dedicated, self-contained Livewire component** — `App\Livewire\Superadmin\Tenants\TenantColors`
(+ `resources/views/livewire/superadmin/tenants/tenant-colors.blade.php`) — surfaced as a new
**"Colors"** tab inside the tenant detail view (one small edit to `tenant-detail.blade.php` tab nav).
Kept separate from `TenantDetail` deliberately: that file is already ~1.3k lines, and colors are a
cohesive, independently-testable unit.

All reads/writes run inside `$tenant->run(...)` (central panel acting on tenant DB), mirroring
`TenantDetail`'s pattern, followed by `Theme::clear()` + `Settings::flushCache()`.

Layout:

```
COLORS · <Tenant>                                              [Reset all] [Save]
┌ Base preset ──────────────────────┐   ┌ Live preview ───────────────────────┐
│ ( Ocean Blue ▾ )   "Seed pickers"  │   │  swatch board of the 13 tokens +     │
│  (applies preset → fills pickers)  │   │  section chips showing each section's │
├ Global palette ───────────────────┤   │  resolved scheme. (MVP: static board; │
│ Brand    ◼ primary    #1D4ED8  🎨  │   │  stretch: <iframe> of public home.)   │
│          ◼ secondary  ◼ accent     │   └──────────────────────────────────────┘
│ Surface  ◼ background ◼ surface ◼ border
│ Text     ◼ text  ◼ text_muted          [Reset token]
│ Nav      ◼ topbar_background ◼ footer_background
│ Status   ◼ success ◼ warning ◼ danger   (fixed — read-only)
├ Per-section colors ───────────────┤
│ Page: ( Home ▾ )                   │
│ ▸ banner     scheme ( custom ▾ )   ◼ background ◼ text …   (pickers when custom)
│ ▸ welcome    scheme ( inherit ▾ )  │
│ ▸ who_we_are scheme ( brand ▾ )    │
│ … (about / contact via page switch)
└────────────────────────────────────┘
```

Component behavior:
- **Base preset** dropdown: selecting one calls `Theme::selectPalette()` and (optionally) clears or
  re-seeds overrides — see §9 open decision. Pickers display the *effective* value (preset value or
  override).
- **Global palette**: each token = swatch + `<input type="color">` + hex text field (kept in sync).
  "Reset token" removes that key from `theme.color_overrides`; "Reset all" clears the whole map.
- **Per-section**: page switcher (home/about/contact) → list of that page's sections (from
  `PageSectionLayout::editorRows`). Each row has a **scheme** dropdown (`inherit|brand|inverted|
  surface|accent|custom`); choosing `custom` reveals per-token pickers for that section. Persists by
  writing the section's `color_scheme`/`colors` back into `theme.sections.{page}` (reuse
  `TenantDetail::saveThemeSections` semantics).
- **Live preview**: v1 = swatch board + per-section chips rendered from the resolved maps; stretch =
  embedded iframe of the tenant public home.

Persistence:
- Global overrides → `ThemeSetting::updateOrCreate(['key'=>'theme.color_overrides'],
  ['value_json'=>$map,'updated_by'=>$id])` → `Theme::clear()`.
- Section colors → write `theme.sections.{page}` via the existing sections-save path →
  `Settings::flushCache()`.

---

## 7. Token set

| Group   | Tokens                                            | Editable |
|---------|---------------------------------------------------|----------|
| Brand   | `primary`, `secondary`, `accent`                  | ✅       |
| Surface | `background`, `surface`, `border`                 | ✅       |
| Text    | `text`, `text_muted`                              | ✅       |
| Nav     | `topbar_background`, `footer_background`           | ✅       |
| Status  | `success`, `warning`, `danger`                    | ❌ fixed |

`sanitizeOverrides()` / `sanitize()` allowlist = the 10 editable tokens.

---

## 8. Validation & accessibility

- **Hex validation:** `/^#([0-9A-Fa-f]{6}|[0-9A-Fa-f]{3})$/`. Applied on save (reject) **and** on read
  (silently drop invalid → never inject a broken value).
- **Token allowlist:** keys not in the 10 editable tokens are dropped.
- **Contrast hint (optional, v1-stretch):** compute WCAG contrast for `text`/`text_muted` against
  `background`/`surface` (and any section override) and show a **non-blocking** warning chip when
  below AA. Does not prevent saving.

---

## 9. Open decision for the plan

- **Preset re-seed behavior:** when the superadmin changes the **base preset** while overrides exist,
  do we (a) keep overrides on top of the new preset, or (b) clear overrides so the preset shows
  clean? Recommended default: **(a) keep**, with an explicit "Reset all" button to clear. Confirm
  during planning; low-risk either way.

---

## 10. Files touched

**Support layer**
- `app/Support/Theme/Theme.php` — extend `all()` select (+`value_json` coalesce); `colors()` merges
  overrides; add `sanitizeOverrides()`; (optional) `colorOverrides()` getter + `saveColorOverrides()`.
- `app/Support/Theme/PageSectionLayout.php` — `resolve()` returns per-section `colors`;
  `editorRows()` returns `color_scheme` + `colors` + available schemes; add `resolveSectionColors()`
  / `expandRecipe()`.
- `config/section_color_schemes.php` — **NEW** named scheme recipes.

**Superadmin UI**
- `app/Livewire/Superadmin/Tenants/TenantColors.php` — **NEW** component.
- `resources/views/livewire/superadmin/tenants/tenant-colors.blade.php` — **NEW** view.
- `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` — add "Colors" tab entry.

**Public render**
- `resources/views/components/public/section-scope.blade.php` — **NEW** wrapper component.
- `resources/views/public/home.blade.php`, `resources/views/public/about.blade.php` — wrap section
  includes with `<x-public.section-scope>`.

**Tests**
- `tests/Unit/Theme/` — `colors()` merges overrides; invalid/disallowed dropped;
  `PageSectionLayout::resolve` returns correct per-section colors for inherit/custom/named schemes;
  `expandRecipe` `@token` expansion; hex validation.
- `tests/Feature/Superadmin/` — `TenantColors` saves global overrides + section schemes (persisted,
  caches flushed); read-back round-trip.
- `tests/Feature/` (HTTP smoke) — tenant public home injects merged `:root` vars; a section with
  overrides emits a `section-scope` wrapper that re-declares **both** the raw token **and** the
  `@theme` alias (e.g. asserts `--color-brand-primary:var(--color-primary)` is present in the wrapper)
  — the drift guard for §5b.

**No migration. No API/route change. No `ApiEndpointDescriptionsSeeder` change.**

---

## 11. Approach chosen

**(A) JSON overrides on existing settings** — reuses the entire resolve/inject pipeline, no schema
change, ships fast. **(B)** a dedicated `tenant_color_palettes` table (reusable named palettes across
tenants) is explicitly deferred and can be added on top of (A) later.
