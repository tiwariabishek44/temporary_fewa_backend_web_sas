# Per-Tenant Custom Colors — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give superadmin a per-tenant Colors page (separate from Theme) with a custom full-palette color picker, preset-then-customize, per-section color overrides, and named per-section color schemes — driving the public website via the existing CSS-custom-property pipeline.

**Architecture:** Colors resolve as a 3-layer cascade — base preset → tenant-global overrides (`theme.color_overrides` JSON) → per-section overrides (extra keys on the existing `theme.sections.{page}` JSON). `Theme::colors()` merges global overrides; `PageSectionLayout::resolve()` resolves per-section maps; a new `<x-public.section-scope>` Blade wrapper re-declares the overridden CSS vars **plus the `@theme` aliases** so derived tokens recompute. A new lazy-loaded `TenantColors` Livewire component is the editor.

**Tech Stack:** Laravel 12, Livewire 3, Tailwind CSS 4 (`@theme` tokens + CSS custom properties), MySQL, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-06-28-per-tenant-custom-colors-design.md`

## Global Constraints

- **No DB migration** — `theme_settings.value_json` and `app_settings.value_json` already exist; `ThemeSetting` already casts `value_json => 'array'`.
- **No API / route / `ApiEndpointDescriptionsSeeder` change** — web + superadmin Livewire only.
- **Editable tokens (10 only):** `primary, secondary, accent, text, text_muted, background, surface, border, topbar_background, footer_background`. **Status colors `success/warning/danger` are NEVER editable** (fixed for accessibility).
- **`theme_settings.updated_by` FK → `admin_users` (tenant DB).** A superadmin has no `admin_users` row, so **pass `null` for `updated_by`** in all tenant theme writes (mirrors `TenantDetail::selectThemePalette` which passes none).
- **Cross-DB:** all tenant reads/writes run inside `$this->tenant->run(fn () => ...)`. Tab data is **lazy-loaded** (cheap `mount()`, separate `load*` method) so the component mounts without a provisioned local tenant DB — exactly like `TenantDetail`.
- **§9 decision (locked):** switching the base preset **keeps** existing overrides on top; only "Reset all" clears them.
- **Every commit:** verify branch in the same bash invocation and stage explicit paths only (never `git add -A`/`.`). Run `vendor/bin/pint` on touched PHP before committing.
- Branch for this work: `feature/per-tenant-custom-colors`.

---

### Task 1: Color token validation on `ColorPalette`

Pure helpers that own which tokens are editable and what a valid hex is. Everything downstream sanitizes through these.

**Files:**
- Modify: `app/Support/Theme/ColorPalette.php`
- Test: `tests/Unit/Theme/ColorPaletteSanitizeTest.php`

**Interfaces:**
- Produces: `ColorPalette::EDITABLE_TOKENS` (`array<int,string>`); `ColorPalette::isValidHex(mixed): bool`; `ColorPalette::sanitize(array): array<string,string>` (keeps only editable tokens with valid hex, in `EDITABLE_TOKENS` order).

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Theme;

use App\Support\Theme\ColorPalette;
use Tests\TestCase;

class ColorPaletteSanitizeTest extends TestCase
{
    public function test_is_valid_hex_accepts_3_and_6_digit_only(): void
    {
        $this->assertTrue(ColorPalette::isValidHex('#FFF'));
        $this->assertTrue(ColorPalette::isValidHex('#1d4ed8'));
        $this->assertFalse(ColorPalette::isValidHex('1D4ED8'));   // no hash
        $this->assertFalse(ColorPalette::isValidHex('#12'));      // wrong length
        $this->assertFalse(ColorPalette::isValidHex('#GGGGGG'));  // non-hex
        $this->assertFalse(ColorPalette::isValidHex(123));        // non-string
        $this->assertFalse(ColorPalette::isValidHex(null));
    }

    public function test_sanitize_keeps_valid_editable_tokens(): void
    {
        $out = ColorPalette::sanitize(['primary' => '#1D4ED8', 'surface' => '#fff']);
        $this->assertSame(['primary' => '#1D4ED8', 'surface' => '#fff'], $out);
    }

    public function test_sanitize_drops_status_and_unknown_tokens(): void
    {
        $out = ColorPalette::sanitize(['primary' => '#1D4ED8', 'success' => '#000000', 'bogus' => '#111111']);
        $this->assertSame(['primary' => '#1D4ED8'], $out);
    }

    public function test_sanitize_drops_invalid_hex_values(): void
    {
        $out = ColorPalette::sanitize(['primary' => 'red', 'secondary' => '#12', 'accent' => 123, 'text' => '#1D4ED8']);
        $this->assertSame(['text' => '#1D4ED8'], $out);
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `php artisan test --filter=ColorPaletteSanitizeTest`
Expected: FAIL — `Error: Call to undefined method App\Support\Theme\ColorPalette::isValidHex()`.

- [ ] **Step 3: Implement the helpers**

Add to `app/Support/Theme/ColorPalette.php` (below the `STATUS_COLORS` const):

```php
    /**
     * The palette tokens a tenant may customize. Status colors are intentionally
     * excluded — they carry fixed semantic meaning (accessibility).
     */
    public const EDITABLE_TOKENS = [
        'primary', 'secondary', 'accent',
        'text', 'text_muted',
        'background', 'surface', 'border',
        'topbar_background', 'footer_background',
    ];

    /**
     * True when $value is a valid 3- or 6-digit hex color (e.g. "#FFF", "#1D4ED8").
     */
    public static function isValidHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $value) === 1;
    }

    /**
     * Keep only EDITABLE_TOKENS whose value is a valid hex color, in token order.
     * Unknown tokens and malformed/non-string values are dropped — defense in
     * depth so a bad override can never reach CSS injection.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, string>
     */
    public static function sanitize(array $overrides): array
    {
        $clean = [];
        foreach (self::EDITABLE_TOKENS as $token) {
            if (array_key_exists($token, $overrides) && self::isValidHex($overrides[$token])) {
                $clean[$token] = $overrides[$token];
            }
        }

        return $clean;
    }
```

- [ ] **Step 4: Run it to verify it passes**

Run: `php artisan test --filter=ColorPaletteSanitizeTest`
Expected: PASS (4 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/per-tenant-custom-colors" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint app/Support/Theme/ColorPalette.php
git add app/Support/Theme/ColorPalette.php tests/Unit/Theme/ColorPaletteSanitizeTest.php
git commit -m "feat(theme): editable-token allowlist + hex sanitize on ColorPalette"
```

---

### Task 2: Tenant-global color overrides on `Theme`

Make `Theme::colors()` merge a per-tenant override map, and make `value_json` readable through the cached `Theme::get()`.

**Files:**
- Modify: `app/Support/Theme/Theme.php` (`all()` ~line 70-85; `colors()` ~line 137)
- Test: `tests/Feature/Theme/ThemeColorOverridesTest.php`

**Interfaces:**
- Consumes: `ColorPalette::sanitize()` (Task 1).
- Produces: `Theme::colorOverrides(): array<string,string>`; `Theme::saveColorOverrides(array $overrides, ?int $updatedBy = null): void`; `Theme::colors()` now returns `ColorPalette::colors(slug)` merged with sanitized overrides (status colors always survive from the base).

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeSetting;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ThemeColorOverridesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Theme::clear();
    }

    public function test_colors_merge_overrides_on_top_of_selected_palette(): void
    {
        Theme::selectPalette('ocean-blue');
        Theme::saveColorOverrides(['primary' => '#123456', 'surface' => '#abcdef']);

        $colors = Theme::colors();

        $this->assertSame('#123456', $colors['primary']);
        $this->assertSame('#abcdef', $colors['surface']);
        $this->assertSame(ColorPalette::colors('ocean-blue')['accent'], $colors['accent'], 'untouched token keeps palette value');
        $this->assertSame('#10B981', $colors['success'], 'status colors stay fixed');
    }

    public function test_invalid_or_disallowed_overrides_are_dropped(): void
    {
        Theme::selectPalette('ocean-blue');
        Theme::saveColorOverrides(['success' => '#000000', 'primary' => 'nope', 'accent' => '#0F0F0F']);

        $colors = Theme::colors();

        $this->assertSame('#10B981', $colors['success']);
        $this->assertSame(ColorPalette::colors('ocean-blue')['primary'], $colors['primary'], 'invalid hex ignored');
        $this->assertSame('#0F0F0F', $colors['accent']);
    }

    public function test_value_json_is_readable_via_theme_get(): void
    {
        ThemeSetting::updateOrCreate(['key' => 'theme.color_overrides'], ['value_json' => ['primary' => '#222222']]);
        Theme::clear();

        $this->assertSame(['primary' => '#222222'], Theme::colorOverrides());
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `php artisan test --filter=ThemeColorOverridesTest`
Expected: FAIL — `Call to undefined method ...Theme::saveColorOverrides()`.

- [ ] **Step 3: Implement**

In `app/Support/Theme/Theme.php`, change `all()` to also select/coalesce `value_json`:

```php
    public static function all(): array
    {
        return Cache::remember(self::cacheKey(), now()->addMinutes(10), function (): array {
            try {
                return ThemeSetting::query()
                    ->select(['key', 'value_string', 'value_bool', 'value_json'])
                    ->get()
                    ->mapWithKeys(function (ThemeSetting $setting): array {
                        return [$setting->key => $setting->value_string ?? $setting->value_bool ?? $setting->value_json];
                    })
                    ->toArray();
            } catch (Throwable) {
                return [];
            }
        });
    }
```

Replace `colors()` and add the two new methods (place near `selectedPalette()`):

```php
    /**
     * The tenant's sanitized global color overrides (token => hex). Empty when none.
     *
     * @return array<string, string>
     */
    public static function colorOverrides(): array
    {
        $stored = self::get('theme.color_overrides', []);

        return ColorPalette::sanitize(is_array($stored) ? $stored : []);
    }

    /**
     * Persist the tenant's global color overrides (sanitized) and bust the cache.
     * updated_by is null: theme_settings.updated_by FKs admin_users (tenant), and
     * the editor is a superadmin with no admin_users row.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function saveColorOverrides(array $overrides, ?int $updatedBy = null): void
    {
        ThemeSetting::updateOrCreate(
            ['key' => 'theme.color_overrides'],
            ['value_json' => ColorPalette::sanitize($overrides), 'updated_by' => $updatedBy]
        );

        self::clear();
    }

    /**
     * Get theme colors: selected palette merged with the tenant's global overrides.
     */
    public static function colors(): array
    {
        return array_merge(
            ColorPalette::colors(self::selectedPalette()),
            self::colorOverrides()
        );
    }
```

- [ ] **Step 4: Run it to verify it passes**

Run: `php artisan test --filter=ThemeColorOverridesTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Run the existing theme suite (regression guard)**

Run: `php artisan test --filter=ThemePresetTest`
Expected: PASS (unchanged — `all()` coalesce is additive).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/per-tenant-custom-colors" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint app/Support/Theme/Theme.php
git add app/Support/Theme/Theme.php tests/Feature/Theme/ThemeColorOverridesTest.php
git commit -m "feat(theme): merge per-tenant color overrides into Theme::colors()"
```

---

### Task 3: Section color schemes + `PageSectionLayout` resolution

Add named, palette-relative schemes and teach the section resolver to emit a per-section color map; plus a pure overlay-merge helper the editor will use.

**Files:**
- Create: `config/section_color_schemes.php`
- Modify: `app/Support/Theme/PageSectionLayout.php` (`resolve()`, `editorRows()`)
- Test: `tests/Unit/Theme/SectionColorResolutionTest.php`, `tests/Feature/Theme/PageSectionLayoutColorsTest.php`

**Interfaces:**
- Consumes: `ColorPalette::sanitize()`; `Theme::colors()`.
- Produces:
  - `PageSectionLayout::colorSchemes(): array<int,string>` (config scheme names + `'custom'`).
  - `PageSectionLayout::expandRecipe(array $recipe, array $globalColors): array<string,string>`.
  - `PageSectionLayout::resolveSectionColors(array $entry, array $globalColors): array<string,string>`.
  - `PageSectionLayout::mergeColorOverlay(array $overlay, array $colorByKey): array` — merges `{key => ['color_scheme'=>..,'colors'=>..]}` into an existing overlay, preserving variant/visible/order and dropping entries that revert to bare `['key'=>...]`.
  - `resolve($page)` rows now include `'colors' => array<string,string>` (empty = inherit).
  - `editorRows($page,$overlay)` rows now include `'color_scheme' => string` and `'colors' => array`.

- [ ] **Step 1: Create the schemes config**

```php
<?php

/*
 * Named per-section color schemes ("multiple color variants per section").
 *
 * Each scheme is a palette-RELATIVE recipe: token => value, where "@<token>"
 * references the tenant's resolved global color for that token and a literal
 * "#hex" is used as-is. PageSectionLayout::expandRecipe() expands "@" refs against
 * Theme::colors() so a scheme adapts to whatever palette/overrides the tenant runs.
 *
 * "inherit" = no override (use the global palette). "custom" is not listed here —
 * it reads the section entry's explicit `colors` map. Add a scheme and it appears
 * in the superadmin Colors picker automatically.
 */
return [
    'inherit' => [],

    'brand' => [
        'background' => '@primary',
        'surface' => '@primary',
        'text' => '#FFFFFF',
        'text_muted' => '#E5E7EB',
    ],

    'inverted' => [
        'background' => '@footer_background',
        'surface' => '@footer_background',
        'text' => '#FFFFFF',
        'text_muted' => '#CBD5E1',
    ],

    'surface' => [
        'background' => '@surface',
        'surface' => '@background',
    ],

    'accent' => [
        'background' => '@accent',
        'surface' => '@accent',
        'text' => '#FFFFFF',
    ],
];
```

- [ ] **Step 2: Write the failing unit test**

```php
<?php

namespace Tests\Unit\Theme;

use App\Support\Theme\PageSectionLayout;
use Tests\TestCase;

class SectionColorResolutionTest extends TestCase
{
    public function test_expand_recipe_resolves_at_refs_and_passes_literals(): void
    {
        $global = ['primary' => '#111111', 'footer_background' => '#000000'];
        $out = PageSectionLayout::expandRecipe(
            ['background' => '@primary', 'text' => '#FFFFFF', 'surface' => '@missing'],
            $global
        );
        $this->assertSame(['text' => '#FFFFFF', 'background' => '#111111'], $out);
    }

    public function test_inherit_and_empty_return_no_override(): void
    {
        $this->assertSame([], PageSectionLayout::resolveSectionColors(['color_scheme' => 'inherit'], ['primary' => '#111111']));
        $this->assertSame([], PageSectionLayout::resolveSectionColors([], ['primary' => '#111111']));
    }

    public function test_custom_uses_sanitized_entry_colors(): void
    {
        $out = PageSectionLayout::resolveSectionColors(
            ['color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'success' => '#fff', 'text' => '#FFFFFF']],
            []
        );
        $this->assertSame(['text' => '#FFFFFF', 'background' => '#0F172A'], $out);
    }

    public function test_named_scheme_expands_against_global(): void
    {
        $out = PageSectionLayout::resolveSectionColors(['color_scheme' => 'brand'], ['primary' => '#1D4ED8']);
        $this->assertSame('#1D4ED8', $out['background']);
        $this->assertSame('#FFFFFF', $out['text']);
    }

    public function test_unknown_scheme_falls_back_to_inherit(): void
    {
        $this->assertSame([], PageSectionLayout::resolveSectionColors(['color_scheme' => 'no-such'], ['primary' => '#111111']));
    }

    public function test_merge_color_overlay_sets_and_clears_fields(): void
    {
        $overlay = [
            ['key' => 'banner', 'variant' => 'split', 'visible' => true, 'order' => 0],
            ['key' => 'welcome', 'color_scheme' => 'brand', 'colors' => []],
        ];

        $merged = PageSectionLayout::mergeColorOverlay($overlay, [
            'banner' => ['color_scheme' => 'custom', 'colors' => ['background' => '#0F172A']],
            'welcome' => ['color_scheme' => 'inherit', 'colors' => []],
        ]);

        $byKey = collect($merged)->keyBy('key');

        // banner: keeps variant/visible/order, gains custom colors
        $this->assertSame('split', $byKey['banner']['variant']);
        $this->assertSame('custom', $byKey['banner']['color_scheme']);
        $this->assertSame(['background' => '#0F172A'], $byKey['banner']['colors']);

        // welcome: reverted to inherit, entry had only color fields → dropped entirely
        $this->assertArrayNotHasKey('welcome', $byKey->all());
    }
}
```

- [ ] **Step 3: Run it to verify it fails**

Run: `php artisan test --filter=SectionColorResolutionTest`
Expected: FAIL — `Call to undefined method ...PageSectionLayout::expandRecipe()`.

- [ ] **Step 4: Implement on `PageSectionLayout`**

Add `use App\Support\Theme\ColorPalette;` is unnecessary (same namespace). Add these methods:

```php
    /**
     * Selectable per-section color scheme names: config schemes + 'custom'.
     *
     * @return array<int, string>
     */
    public static function colorSchemes(): array
    {
        return [...array_keys(config('section_color_schemes', ['inherit' => []])), 'custom'];
    }

    /**
     * Expand a scheme recipe against a resolved global color map. "@token" → the
     * global token's hex; literal "#hex" passes through. Sanitized to editable
     * tokens with valid hex.
     *
     * @param  array<string, string>  $recipe
     * @param  array<string, string>  $globalColors
     * @return array<string, string>
     */
    public static function expandRecipe(array $recipe, array $globalColors): array
    {
        $expanded = [];
        foreach ($recipe as $token => $value) {
            if (is_string($value) && str_starts_with($value, '@')) {
                $ref = substr($value, 1);
                if (isset($globalColors[$ref])) {
                    $expanded[$token] = $globalColors[$ref];
                }
            } else {
                $expanded[$token] = $value;
            }
        }

        return ColorPalette::sanitize($expanded);
    }

    /**
     * Resolve one section's effective color override map (token => hex) from its
     * stored color_scheme/colors and the resolved global colors. Empty = inherit.
     *
     * @param  array<string, mixed>   $entry
     * @param  array<string, string>  $globalColors
     * @return array<string, string>
     */
    public static function resolveSectionColors(array $entry, array $globalColors): array
    {
        $scheme = $entry['color_scheme'] ?? 'inherit';

        if ($scheme === 'inherit' || $scheme === '') {
            return [];
        }

        if ($scheme === 'custom') {
            return ColorPalette::sanitize(is_array($entry['colors'] ?? null) ? $entry['colors'] : []);
        }

        $recipe = config("section_color_schemes.{$scheme}");

        return is_array($recipe) ? self::expandRecipe($recipe, $globalColors) : [];
    }

    /**
     * Merge a {key => ['color_scheme'=>..,'colors'=>..]} map into an existing
     * sections overlay, preserving variant/visible/order. Sections that revert to
     * 'inherit' have their color fields stripped; entries left with only 'key'
     * are dropped to keep the overlay tidy.
     *
     * @param  array<int, array<string, mixed>>  $overlay
     * @param  array<string, array<string, mixed>>  $colorByKey
     * @return array<int, array<string, mixed>>
     */
    public static function mergeColorOverlay(array $overlay, array $colorByKey): array
    {
        $byKey = [];
        foreach ($overlay as $entry) {
            if (is_array($entry) && isset($entry['key'])) {
                $byKey[$entry['key']] = $entry;
            }
        }

        foreach ($colorByKey as $key => $color) {
            $entry = $byKey[$key] ?? ['key' => $key];
            $scheme = $color['color_scheme'] ?? 'inherit';

            if ($scheme === 'inherit') {
                unset($entry['color_scheme'], $entry['colors']);
            } else {
                $entry['color_scheme'] = $scheme;
                $entry['colors'] = $scheme === 'custom'
                    ? ColorPalette::sanitize($color['colors'] ?? [])
                    : [];
            }

            $byKey[$key] = $entry;
        }

        return array_values(array_filter($byKey, fn (array $e): bool => count($e) > 1));
    }
```

Then thread colors through `resolve()` and `editorRows()`:

```php
    public static function resolve(string $page): array
    {
        $overlay = Settings::getArray("theme.sections.{$page}", []);
        $rows = self::merge($page, $overlay);

        $colorByKey = collect($overlay)
            ->filter(fn ($e): bool => is_array($e) && isset($e['key']))
            ->keyBy('key');
        $globalColors = Theme::colors();

        return array_values(array_map(
            fn (array $s): array => [
                'key' => $s['key'],
                'variant' => $s['variant'],
                'colors' => self::resolveSectionColors($colorByKey->get($s['key'], []), $globalColors),
            ],
            array_filter($rows, fn (array $s): bool => $s['visible'])
        ));
    }
```

In `editorRows()`, build the same `$colorByKey` from `$overlay` and add two keys to each returned row:

```php
    public static function editorRows(string $page, array $overlay): array
    {
        $manifest = self::manifest($page);
        $colorByKey = collect($overlay)
            ->filter(fn ($e): bool => is_array($e) && isset($e['key']))
            ->keyBy('key');

        return array_map(function (array $row) use ($manifest, $colorByKey): array {
            $entry = $colorByKey->get($row['key'], []);

            return [
                'key' => $row['key'],
                'label' => self::label($row['key']),
                'visible' => $row['visible'],
                'order' => $row['order'],
                'variant' => $row['variant'],
                'variants' => $manifest[$row['key']] ?? ['default'],
                'color_scheme' => $entry['color_scheme'] ?? 'inherit',
                'colors' => is_array($entry['colors'] ?? null) ? ColorPalette::sanitize($entry['colors']) : [],
            ];
        }, self::merge($page, $overlay));
    }
```

- [ ] **Step 5: Run the unit test to verify it passes**

Run: `php artisan test --filter=SectionColorResolutionTest`
Expected: PASS (6 tests).

- [ ] **Step 6: Write + run the feature test (resolver over a seeded overlay)**

```php
<?php

namespace Tests\Feature\Theme;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PageSectionLayoutColorsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        Theme::clear();
    }

    public function test_no_overlay_yields_empty_colors_for_every_section(): void
    {
        foreach (PageSectionLayout::resolve('home') as $section) {
            $this->assertSame([], $section['colors'], "{$section['key']} should inherit");
        }
    }

    public function test_custom_section_colors_are_resolved(): void
    {
        AppSetting::updateValue('theme.sections.home', ['value_json' => [
            ['key' => 'banner', 'color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'text' => '#FFFFFF']],
        ]]);
        Settings::flushCache();

        $byKey = collect(PageSectionLayout::resolve('home'))->keyBy('key');

        $this->assertSame(['text' => '#FFFFFF', 'background' => '#0F172A'], $byKey['banner']['colors']);
        $this->assertSame([], $byKey['welcome']['colors'], 'other sections still inherit');
    }
}
```

Run: `php artisan test --filter=PageSectionLayoutColorsTest`
Expected: PASS (2 tests).

- [ ] **Step 7: Regression guard — existing resolver tests still pass**

Run: `php artisan test --filter=PageSectionLayoutTest`
Expected: PASS (the added `colors` key is additive; existing assertions read `key`/`variant`).

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/per-tenant-custom-colors" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint app/Support/Theme/PageSectionLayout.php config/section_color_schemes.php
git add config/section_color_schemes.php app/Support/Theme/PageSectionLayout.php \
        tests/Unit/Theme/SectionColorResolutionTest.php tests/Feature/Theme/PageSectionLayoutColorsTest.php
git commit -m "feat(theme): per-section color schemes + resolver color maps"
```

---

### Task 4: `<x-public.section-scope>` wrapper + render wiring

Apply per-section colors on the public site by re-declaring the overridden CSS vars **and** the `@theme` aliases (so derived tokens recompute — see spec §5b).

**Files:**
- Create: `resources/views/components/public/section-scope.blade.php`
- Modify: `resources/views/public/home.blade.php`, `resources/views/public/about.blade.php`
- Test: `tests/Feature/Web/SectionScopeRenderTest.php`

**Interfaces:**
- Consumes: `resolve($page)` rows carrying `'colors'` (Task 3).
- Produces: a Blade component `<x-public.section-scope :colors="[...]">…</x-public.section-scope>` that wraps its slot in a `<div style="…">` carrying raw token vars + `@theme` aliases when `$colors` is non-empty, and renders the bare slot otherwise.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectionScopeRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        Theme::clear();
        app()->setLocale('en');
    }

    private function renderHome(): string
    {
        return view('public.home', [
            'home' => HomePageRepository::forWeb('en'),
            'locale' => 'en',
            'latestDownloads' => [],
            'latestPressReleases' => [],
            'latestNotices' => [],
            'upcomingEvents' => [],
            'sections' => PageSectionLayout::resolve('home'),
        ])->render();
    }

    public function test_custom_section_emits_scope_wrapper_with_raw_and_alias_vars(): void
    {
        AppSetting::updateValue('theme.sections.home', ['value_json' => [
            ['key' => 'banner', 'color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'text' => '#FFFFFF']],
        ]]);
        Settings::flushCache();

        $html = $this->renderHome();

        $this->assertStringContainsString('--color-background:#0F172A', $html);
        $this->assertStringContainsString('--color-text:#FFFFFF', $html);
        // Drift guard (spec §5b): derived alias re-declared so it recomputes under override.
        $this->assertStringContainsString('--color-brand-primary:var(--color-primary)', $html);
    }

    public function test_no_overrides_emits_no_scope_style(): void
    {
        $html = $this->renderHome();
        $this->assertStringNotContainsString('--color-brand-primary:var(--color-primary)', $html);
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `php artisan test --filter=SectionScopeRenderTest`
Expected: FAIL — `test_custom_section_emits_scope_wrapper...` fails (no wrapper yet; `--color-background:#0F172A` absent).

- [ ] **Step 3: Create the component**

`resources/views/components/public/section-scope.blade.php`:

```blade
@props(['colors' => []])
{{--
  Scopes a public section to a per-section color override. Re-declares the
  overridden RAW palette vars AND the @theme alias/derived tokens so that tokens
  like --color-brand-primary (computed at :root from --color-primary) recompute
  against the override inside this subtree. Same-name tokens (surface/border/text)
  are covered by the raw loop and must NOT be re-aliased (would self-reference).
  Keep the alias block in sync with resources/css/app.css @theme (lines 50-62).
--}}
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

- [ ] **Step 4: Wire the home render loop**

Replace the body of `resources/views/public/home.blade.php`:

```blade
@extends('layouts.public')

@section('title', __('nav.public.home'))

@section('content')
    @foreach ($sections as $section)
        <x-public.section-scope :colors="$section['colors'] ?? []">
            @include("public.home.sections.{$section['key']}.{$section['variant']}")
        </x-public.section-scope>
    @endforeach
@endsection
```

- [ ] **Step 5: Wire the about render loop**

Open `resources/views/public/about.blade.php`, find its `@foreach ($sections as $section)` loop (same shape as home), and wrap the `@include(...)` with the identical `<x-public.section-scope :colors="$section['colors'] ?? []"> ... </x-public.section-scope>`. (`PublicAboutController:21` already passes `sections` from `PageSectionLayout::resolve('about')`, so the rows carry `colors` after Task 3.)

- [ ] **Step 6: Run it to verify it passes**

Run: `php artisan test --filter=SectionScopeRenderTest`
Expected: PASS (2 tests).

- [ ] **Step 7: Regression guard — existing render tests still pass**

Run: `php artisan test --filter=HomeSectionRenderTest && php artisan test --filter=AboutSectionRenderTest && php artisan test --filter=HomeSectionVariantsRenderTest`
Expected: PASS (no overlay ⇒ empty colors ⇒ bare slot ⇒ identical output/ordering).

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/per-tenant-custom-colors" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add resources/views/components/public/section-scope.blade.php \
        resources/views/public/home.blade.php resources/views/public/about.blade.php \
        tests/Feature/Web/SectionScopeRenderTest.php
git commit -m "feat(public): per-section color scope wrapper on home/about"
```

---

### Task 5: `TenantColors` superadmin Livewire component + Colors tab

The editor: base-preset seeding, global token pickers, per-section scheme/custom pickers. Mirrors `TenantDetail`'s lazy-load + `$tenant->run()` pattern; in-memory ops are unit-tested (cross-DB save is verified live, per existing convention).

**Files:**
- Create: `app/Livewire/Superadmin/Tenants/TenantColors.php`
- Create: `resources/views/livewire/superadmin/tenants/tenant-colors.blade.php`
- Modify: `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` (add Colors tab)
- Test: `tests/Feature/Livewire/Superadmin/Tenants/TenantColorsTest.php`

**Interfaces:**
- Consumes: `ColorPalette::{all,EDITABLE_TOKENS,isValidHex,sanitize}`, `Theme::{selectedPalette,colorOverrides,saveColorOverrides,selectPalette}`, `PageSectionLayout::{colorSchemes,editorRows,mergeColorOverlay}`, `Settings::getArray`, `AppSetting::updateValue`.
- Produces: Livewire component `superadmin.tenants.tenant-colors` with public methods `loadColorsTab`, `setToken`, `resetToken`, `resetAllOverrides`, `setSectionScheme`, `setSectionColor`, `selectBasePalette`, `saveOverrides`, `saveSectionColors`.

- [ ] **Step 1: Write the failing test (in-memory editor ops)**

```php
<?php

namespace Tests\Feature\Livewire\Superadmin\Tenants;

use App\Livewire\Superadmin\Tenants\TenantColors;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantColorsTest extends TestCase
{
    use RefreshDatabase;

    protected function connectionsToTransact(): array
    {
        return ['mysql', 'central'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class]);

        $admin = SuperadminUser::create([
            'name' => 'Sup',
            'email' => 'sup+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    private function makeTenant(): Tenant
    {
        $suffix = uniqid();

        return Tenant::create([
            'id' => "colors-{$suffix}",
            'slug' => "colors-{$suffix}",
            'name' => 'Colors Test',
            'status' => 'active',
            'admin_email' => "admin-{$suffix}@example.test",
            'admin_name' => 'Admin',
        ]);
    }

    private function rows(): array
    {
        return [
            ['key' => 'banner', 'label' => 'Banner', 'visible' => true, 'order' => 0, 'variant' => 'default', 'variants' => ['default'], 'color_scheme' => 'inherit', 'colors' => []],
            ['key' => 'welcome', 'label' => 'Welcome', 'visible' => true, 'order' => 1, 'variant' => 'default', 'variants' => ['default'], 'color_scheme' => 'inherit', 'colors' => []],
        ];
    }

    public function test_set_token_stores_valid_override_and_ignores_invalid(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->call('setToken', 'primary', '#123456')
            ->assertSet('overrides.primary', '#123456')
            ->call('setToken', 'primary', 'not-a-hex')
            ->assertSet('overrides.primary', '#123456')          // unchanged
            ->call('setToken', 'success', '#000000')             // disallowed token
            ->tap(fn ($c) => $this->assertArrayNotHasKey('success', $c->get('overrides')));
    }

    public function test_reset_token_and_reset_all(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('overrides', ['primary' => '#111111', 'accent' => '#222222'])
            ->call('resetToken', 'primary')
            ->tap(fn ($c) => $this->assertArrayNotHasKey('primary', $c->get('overrides')))
            ->call('resetAllOverrides')
            ->assertSet('overrides', []);
    }

    public function test_set_section_scheme_clears_custom_colors_for_non_custom(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('sectionRows', $this->rows())
            ->call('setSectionColor', 0, 'background', '#0F172A')   // flips to custom
            ->tap(fn ($c) => $this->assertSame('custom', $c->get('sectionRows')[0]['color_scheme']))
            ->tap(fn ($c) => $this->assertSame(['background' => '#0F172A'], $c->get('sectionRows')[0]['colors']))
            ->call('setSectionScheme', 0, 'brand')                 // non-custom clears colors
            ->tap(fn ($c) => $this->assertSame('brand', $c->get('sectionRows')[0]['color_scheme']))
            ->tap(fn ($c) => $this->assertSame([], $c->get('sectionRows')[0]['colors']));
    }

    public function test_select_unknown_base_palette_is_a_noop(): void
    {
        Livewire::test(TenantColors::class, ['tenant' => $this->makeTenant()])
            ->set('basePalette', 'ocean-blue')
            ->call('selectBasePalette', 'no-such-palette')
            ->assertSet('basePalette', 'ocean-blue');
    }
}
```

- [ ] **Step 2: Run it to verify it fails**

Run: `php artisan test --filter=TenantColorsTest`
Expected: FAIL — `Class "App\Livewire\Superadmin\Tenants\TenantColors" not found`.

- [ ] **Step 3: Implement the component**

`app/Livewire/Superadmin/Tenants/TenantColors.php`:

```php
<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Livewire\Component;

/**
 * Superadmin per-tenant Colors editor (separate from the Theme tab). Edits the
 * tenant's global color overrides (theme.color_overrides) and per-section color
 * schemes (theme.sections.{page}). Lazy-loaded: mount() is cheap; loadColorsTab()
 * does the cross-DB read inside $tenant->run() (called via wire:init).
 *
 * theme_settings.updated_by FKs admin_users (tenant); a superadmin has no such
 * row, so all tenant theme writes pass updated_by = null.
 */
class TenantColors extends Component
{
    public Tenant $tenant;

    public string $page = 'home';

    public string $basePalette = '';

    /** @var array<string, string> token => hex */
    public array $overrides = [];

    /** @var array<int, array<string, mixed>> editorRows incl color_scheme/colors */
    public array $sectionRows = [];

    public bool $loaded = false;

    /** @var array<string, array<string, mixed>> */
    public array $palettes = [];

    /** @var array<int, string> */
    public array $editableTokens = [];

    /** @var array<int, string> */
    public array $schemes = [];

    public function mount(): void
    {
        $this->palettes = ColorPalette::all();
        $this->editableTokens = ColorPalette::EDITABLE_TOKENS;
        $this->schemes = PageSectionLayout::colorSchemes();
    }

    public function loadColorsTab(): void
    {
        [$palette, $overrides, $rows] = $this->tenant->run(fn (): array => [
            Theme::selectedPalette(),
            Theme::colorOverrides(),
            PageSectionLayout::editorRows($this->page, Settings::getArray("theme.sections.{$this->page}", [])),
        ]);

        $this->basePalette = $palette;
        $this->overrides = $overrides;
        $this->sectionRows = $rows;
        $this->loaded = true;
    }

    public function switchPage(string $page): void
    {
        if (! in_array($page, ['home', 'about', 'contact'], true)) {
            return;
        }
        $this->page = $page;
        $this->loadColorsTab();
    }

    public function setToken(string $token, string $hex): void
    {
        if (! in_array($token, ColorPalette::EDITABLE_TOKENS, true) || ! ColorPalette::isValidHex($hex)) {
            return;
        }
        $this->overrides[$token] = $hex;
    }

    public function resetToken(string $token): void
    {
        unset($this->overrides[$token]);
    }

    public function resetAllOverrides(): void
    {
        $this->overrides = [];
    }

    public function setSectionScheme(int $index, string $scheme): void
    {
        if (! isset($this->sectionRows[$index]) || ! in_array($scheme, PageSectionLayout::colorSchemes(), true)) {
            return;
        }
        $this->sectionRows[$index]['color_scheme'] = $scheme;
        if ($scheme !== 'custom') {
            $this->sectionRows[$index]['colors'] = [];
        }
    }

    public function setSectionColor(int $index, string $token, string $hex): void
    {
        if (! isset($this->sectionRows[$index])) {
            return;
        }
        if (! in_array($token, ColorPalette::EDITABLE_TOKENS, true) || ! ColorPalette::isValidHex($hex)) {
            return;
        }
        $this->sectionRows[$index]['color_scheme'] = 'custom';
        $this->sectionRows[$index]['colors'][$token] = $hex;
    }

    public function selectBasePalette(string $slug): void
    {
        if (! ColorPalette::get($slug)) {
            return; // unknown — noop (before any tenant-DB call)
        }
        // §9: keep overrides on top of the new preset (do not clear $this->overrides).
        $this->tenant->run(fn () => Theme::selectPalette($slug));
        $this->basePalette = $slug;
    }

    public function saveOverrides(): void
    {
        $clean = ColorPalette::sanitize($this->overrides);
        $this->tenant->run(fn () => Theme::saveColorOverrides($clean));
        $this->overrides = $clean;
        session()->flash('colors_status', 'Global colors saved.');
    }

    public function saveSectionColors(): void
    {
        $page = $this->page;
        $colorByKey = [];
        foreach ($this->sectionRows as $row) {
            $colorByKey[$row['key']] = [
                'color_scheme' => $row['color_scheme'] ?? 'inherit',
                'colors' => ColorPalette::sanitize($row['colors'] ?? []),
            ];
        }

        $this->tenant->run(function () use ($page, $colorByKey): void {
            $overlay = PageSectionLayout::mergeColorOverlay(
                Settings::getArray("theme.sections.{$page}", []),
                $colorByKey
            );
            AppSetting::updateValue("theme.sections.{$page}", ['value_json' => $overlay]);
            Settings::flushCache();
        });

        session()->flash('colors_status', 'Section colors saved.');
    }

    public function render()
    {
        return view('livewire.superadmin.tenants.tenant-colors');
    }
}
```

- [ ] **Step 4: Run it to verify it passes**

Run: `php artisan test --filter=TenantColorsTest`
Expected: PASS (4 tests). (None of the asserted methods hit `$tenant->run()`.)

- [ ] **Step 5: Create the view**

`resources/views/livewire/superadmin/tenants/tenant-colors.blade.php`. The superadmin panel is a **dark** theme (`bg-gray-900`/`border-gray-800`/`text-gray-400`, status via `text-status-success`) — match the sibling Theme tab (tenant design tokens like `text-text` are NOT used here; `InjectThemeVariables` skips the central domain):

```blade
<div wire:init="loadColorsTab" class="space-y-6">
    @if (session('colors_status'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">{{ session('colors_status') }}</div>
    @endif

    @unless ($loaded)
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 text-sm text-gray-400">
            Colors live in the tenant database. <button wire:click="loadColorsTab" class="text-brand-primary underline">Retry load</button>.
        </div>
    @else
        {{-- Base preset --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Base Preset</h3>
            <p class="mb-4 text-xs text-gray-500">Seeds the pickers. Switching keeps your custom overrides on top.</p>
            <select wire:change="selectBasePalette($event.target.value)"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                @foreach ($palettes as $slug => $p)
                    <option value="{{ $slug }}" @selected($basePalette === $slug)>{{ $p['label'] }}</option>
                @endforeach
            </select>
        </div>

        {{-- Global palette --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Global Palette</h3>
                <div class="flex gap-3">
                    <button type="button" wire:click="resetAllOverrides" class="text-xs text-gray-400 underline hover:text-gray-200">Reset all</button>
                    <button type="button" wire:click="saveOverrides" class="rounded-lg bg-brand-primary px-3 py-1.5 text-sm font-medium text-white">Save colors</button>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($editableTokens as $token)
                    <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 px-3 py-2 text-sm text-gray-300">
                        <input type="color" value="{{ $overrides[$token] ?? '#ffffff' }}"
                               wire:change="setToken('{{ $token }}', $event.target.value)"
                               class="h-7 w-7 shrink-0 cursor-pointer rounded border border-black/20 bg-transparent">
                        <span class="flex-1">{{ str_replace('_', ' ', $token) }}</span>
                        @if (isset($overrides[$token]))
                            <button type="button" wire:click="resetToken('{{ $token }}')" class="text-xs text-gray-500 hover:text-gray-300">✕</button>
                        @endif
                    </label>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-gray-500">Status colors (success / warning / danger) are fixed.</p>
        </div>

        {{-- Per-section colors --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Per-Section Colors</h3>
                <div class="flex items-center gap-3">
                    <select wire:change="switchPage($event.target.value)"
                        class="rounded-lg border border-gray-700 bg-gray-800 px-2 py-1 text-sm text-gray-200">
                        @foreach (['home', 'about', 'contact'] as $pg)
                            <option value="{{ $pg }}" @selected($page === $pg)>{{ ucfirst($pg) }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="saveSectionColors" class="rounded-lg bg-brand-primary px-3 py-1.5 text-sm font-medium text-white">Save sections</button>
                </div>
            </div>
            <div class="space-y-2">
                @foreach ($sectionRows as $i => $row)
                    <div class="rounded-lg border border-gray-700 bg-gray-800/50 px-3 py-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-200">{{ $row['label'] }}</span>
                            <select wire:change="setSectionScheme({{ $i }}, $event.target.value)"
                                class="rounded-lg border border-gray-700 bg-gray-800 px-2 py-1 text-sm text-gray-200">
                                @foreach ($schemes as $scheme)
                                    <option value="{{ $scheme }}" @selected(($row['color_scheme'] ?? 'inherit') === $scheme)>{{ ucfirst($scheme) }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (($row['color_scheme'] ?? 'inherit') === 'custom')
                            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                @foreach (['background', 'surface', 'text', 'text_muted', 'primary'] as $token)
                                    <label class="flex items-center gap-1 text-xs text-gray-400">
                                        <input type="color" value="{{ $row['colors'][$token] ?? '#ffffff' }}"
                                               wire:change="setSectionColor({{ $i }}, '{{ $token }}', $event.target.value)"
                                               class="h-6 w-6 cursor-pointer rounded border border-black/20 bg-transparent">
                                        {{ str_replace('_', ' ', $token) }}
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endunless
</div>
```

- [ ] **Step 6: Add the Colors tab to tenant-detail**

`switchTab()` (TenantDetail.php:234-236) is `$this->activeTab = $tab;` with **no allowlist**, so only two edits to `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` are needed.

(a) On line ~73, add `'colors' => 'Colors'` to the tab array, right after `'theme' => 'Theme'`:

```blade
@foreach (['overview' => 'Overview', 'subscription' => 'Subscription', 'modules' => 'Modules', 'mobile-ui' => 'Mobile UI', 'theme' => 'Theme', 'colors' => 'Colors', 'menu' => 'Menu', 'domains' => 'Domains', 'secrets' => 'Secrets', 'exports' => 'Exports', 'settings' => 'Settings', 'legal' => 'Legal', 'pages' => 'Pages', 'member-types' => 'Member Types'] as $tab => $label)
```

(b) Add a panel block next to the other `@if ($activeTab === ...)` blocks (mirrors the `secrets-tab` pattern at line ~808):

```blade
@if ($activeTab === 'colors')
    <livewire:superadmin.tenants.tenant-colors :tenant="$tenant" :key="'colors-'.$tenant->id" />
@endif
```

(The component self-loads via `wire:init="loadColorsTab"`, so the panel needs no extra wiring.)

- [ ] **Step 7: Verify component renders in isolation (smoke)**

Run: `php artisan test --filter=TenantColorsTest`
Expected: PASS (rendering the view via Livewire::test exercises the blade; a blade syntax error would fail mount).

- [ ] **Step 8: Full suite**

Run: `php artisan test --filter=Theme && php artisan test --filter=SectionScope && php artisan test --filter=TenantColors && php artisan test --filter=PageSectionLayout`
Expected: all PASS.

- [ ] **Step 9: Commit**

```bash
[ "$(git branch --show-current)" = "feature/per-tenant-custom-colors" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint app/Livewire/Superadmin/Tenants/TenantColors.php
git add app/Livewire/Superadmin/Tenants/TenantColors.php \
        resources/views/livewire/superadmin/tenants/tenant-colors.blade.php \
        resources/views/livewire/superadmin/tenants/tenant-detail.blade.php \
        tests/Feature/Livewire/Superadmin/Tenants/TenantColorsTest.php
git commit -m "feat(superadmin): per-tenant Colors tab (global + per-section pickers)"
```

---

## Post-implementation verification (before PR)

- [ ] `composer test` green (or at minimum the filtered suites in Tasks 1-5).
- [ ] `vendor/bin/pint --test` clean on all touched files.
- [ ] Manual/browser check on a locally-runnable tenant (see memory `reference_run_tenant_site_locally`): superadmin Colors tab → set a global primary → public home reflects it; set a section to `custom`/`brand` → that section recolors while siblings don't. (Cross-DB save isn't covered by local tests, so this is the live confirmation the existing convention relies on.)
- [ ] Adversarial diff review (per CLAUDE.md review gate) before merge.

## Notes for the executor

- **Backward compatibility is the recurring risk.** Tasks 2-4 each add an *additive* field; the regression-guard steps (2.5, 3.7, 4.7) exist to prove existing behavior is unchanged. Do not skip them.
- **The `@theme` alias block in `section-scope.blade.php` duplicates `resources/css/app.css` lines 50-62.** If app.css `@theme` changes, update the wrapper. The drift-guard assertion in `SectionScopeRenderTest` is the early-warning.
- **Tenant cross-DB writes (`selectBasePalette`, `saveOverrides`, `saveSectionColors`, `loadColorsTab`) are not exercised by local feature tests** by design (no provisioned tenant DB locally) — matching `TenantDetailThemeTabTest`. They're confirmed in the live browser check.
