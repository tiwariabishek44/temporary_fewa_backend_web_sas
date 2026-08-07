# Superadmin Menu Variant Preview — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** In Superadmin → Tenant → Menu tab, render each public navbar variant (Classic/Centered/Compact) using the tenant's REAL menu items + logo (not hardcoded placeholders), with click-to-select + a single Apply button.

**Architecture:** Extract the navbar link-resolution logic out of `App\View\Components\Public\Navigation` into a shared `App\Support\Cms\NavLinkResolver` (single source of truth). The live public navbar and the superadmin preview both call it, so the preview can never drift from the live site. The superadmin `loadMenuPane()` calls the resolver inside `$tenant->run()`; the picker UI moves to Alpine-driven selection + one Livewire Apply action.

**Tech Stack:** Laravel 12, Livewire 3, Alpine.js, Tailwind 4, PHPUnit (MySQL test DB via `RefreshTwoDatabases`).

**Spec:** `docs/superpowers/specs/2026-06-01-superadmin-menu-variant-preview-design.md`
**Visual reference:** `docs/mockups/menu-preview.html`

**Working dir:** all paths are relative to the repo root (`web/`), inside the worktree `.claude/worktrees/ui-ux-frontend-menus`. Run tests with `php artisan test`.

---

## Task 1: Extract `NavLinkResolver` (shared navbar link builder)

**Files:**
- Create: `app/Support/Cms/NavLinkResolver.php`
- Test: `tests/Unit/Support/Cms/NavLinkResolverTest.php`

The resolver has two entry points: `navbar()` reads the tenant's `cms.menu_config` from Settings (needs tenant context), and `fromNodes()` resolves an explicit node list (pure w.r.t. Settings → unit-testable). The node→link logic is moved verbatim from `Public\Navigation`.

- [ ] **Step 1: Write the failing unit test**

Create `tests/Unit/Support/Cms/NavLinkResolverTest.php`:

```php
<?php

namespace Tests\Unit\Support\Cms;

use App\Support\Cms\NavLinkResolver;
use Tests\TestCase;

/**
 * Unit tests for the shared navbar link resolver. Exercises fromNodes()
 * directly (no Settings / tenant DB needed) — only the Laravel app boot for
 * route() resolution, which Tests\TestCase provides.
 */
class NavLinkResolverTest extends TestCase
{
    private array $modules = ['cms_pages' => true, 'events' => true, 'media_gallery' => true];

    public function test_resolves_visible_page_node_to_a_link(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृह', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertCount(1, $links);
        $this->assertSame('Home', $links[0]['label']);
        $this->assertSame(route('public.home'), $links[0]['href']);
        $this->assertArrayHasKey('active', $links[0]);
    }

    public function test_skips_hidden_nodes(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => '', 'visible' => false, 'page_key' => 'home', 'module' => null],
        ];

        $this->assertSame([], NavLinkResolver::fromNodes($nodes, 'en', $this->modules));
    }

    public function test_drops_page_node_whose_module_is_disabled(): void
    {
        $nodes = [
            ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', ['events' => false]);

        $this->assertSame([], $links);
    }

    public function test_uses_nepali_label_when_locale_is_ne(): void
    {
        $nodes = [
            ['id' => 'page.home', 'type' => 'page', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'visible' => true, 'page_key' => 'home', 'module' => null],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'ne', $this->modules);

        $this->assertSame('गृहपृष्ठ', $links[0]['label']);
    }

    public function test_resolves_custom_link_node(): void
    {
        $nodes = [
            ['id' => 'link.blog', 'type' => 'link', 'label_en' => 'Blog', 'label_ne' => '', 'visible' => true, 'url' => 'https://blog.example.com', 'open_in_new' => true],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertSame('https://blog.example.com', $links[0]['href']);
        $this->assertTrue($links[0]['open_in_new']);
    }

    public function test_dropdown_with_visible_children_is_kept(): void
    {
        $nodes = [
            ['id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'visible' => true, 'children' => [
                ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
            ]],
        ];

        $links = NavLinkResolver::fromNodes($nodes, 'en', $this->modules);

        $this->assertSame('More', $links[0]['label']);
        $this->assertArrayHasKey('children', $links[0]);
        $this->assertCount(1, $links[0]['children']);
    }

    public function test_dropdown_with_all_children_disabled_is_dropped(): void
    {
        $nodes = [
            ['id' => 'dropdown.more', 'type' => 'dropdown', 'label_en' => 'More', 'label_ne' => '', 'visible' => true, 'children' => [
                ['id' => 'page.events', 'type' => 'page', 'label_en' => 'Events', 'label_ne' => '', 'visible' => true, 'page_key' => 'events', 'module' => 'events'],
            ]],
        ];

        $this->assertSame([], NavLinkResolver::fromNodes($nodes, 'en', ['events' => false]));
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=NavLinkResolverTest`
Expected: FAIL — `Class "App\Support\Cms\NavLinkResolver" not found`.

- [ ] **Step 3: Create the resolver**

Create `app/Support/Cms/NavLinkResolver.php`:

```php
<?php

namespace App\Support\Cms;

use App\Support\Settings\Settings;

/**
 * Builds the public navbar link tree from the tenant's `cms.menu_config`.
 *
 * Single source of truth shared by the live public navbar
 * (App\View\Components\Public\Navigation) and the superadmin Menu-tab variant
 * preview (App\Livewire\Superadmin\Tenants\TenantDetail::loadMenuPane). Both
 * call this so the preview can never diverge from the live site.
 *
 * `navbar()` must run inside the relevant tenant context (it reads Settings and
 * resolves `public.*` route names). `fromNodes()` is pure w.r.t. Settings and
 * is the unit-testable core.
 */
class NavLinkResolver
{
    /**
     * Resolve the navbar links for the current tenant context.
     *
     * @param  array<string, bool>  $modules  e.g. Settings::enabledModules()
     * @return array<int, array<string, mixed>>  [{label, href, active, module, children?}]
     */
    public static function navbar(string $locale, array $modules): array
    {
        // When CMS is disabled the public site uses a standalone minimal-home
        // layout that renders no menu — mirror that (empty navbar).
        if (! ($modules['cms_pages'] ?? false)) {
            return [];
        }

        $rawConfig = Settings::getArray('cms.menu_config', []);
        $nodes = MenuTree::fromConfig(empty($rawConfig) ? null : $rawConfig);

        return self::fromNodes(MenuTree::navbarNodes($nodes), $locale, $modules);
    }

    /**
     * Resolve an explicit list of navbar tree nodes into link arrays.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  array<string, bool>  $modules
     * @return array<int, array<string, mixed>>
     */
    public static function fromNodes(array $nodes, string $locale, array $modules): array
    {
        $links = [];

        foreach ($nodes as $node) {
            if (! ($node['visible'] ?? true)) {
                continue;
            }

            $resolved = self::resolveNode($node, $locale, $modules);

            if ($resolved !== null) {
                $links[] = $resolved;
            }
        }

        return $links;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolveNode(array $node, string $locale, array $modules): ?array
    {
        $label = $locale === 'ne' && ! empty($node['label_ne'])
            ? $node['label_ne']
            : $node['label_en'];

        return match ($node['type'] ?? 'page') {
            'page' => self::resolvePageNode($node, $label, $modules),
            'link' => self::resolveLinkNode($node, $label),
            'dropdown' => self::resolveDropdownNode($node, $label, $locale, $modules),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolvePageNode(array $node, string $label, array $modules): ?array
    {
        $pageKey = $node['page_key'] ?? '';
        $module = $node['module'] ?? null;

        if ($module && ! ($modules[$module] ?? false)) {
            return null;
        }

        $routeInfo = MenuTree::pageKeyRoute($pageKey);

        if (! $routeInfo) {
            return null;
        }

        try {
            $href = route($routeInfo['route']);
            $active = request()->routeIs($routeInfo['active_pattern']);
        } catch (\Exception) {
            return null;
        }

        return ['label' => $label, 'href' => $href, 'active' => $active, 'module' => $module];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function resolveLinkNode(array $node, string $label): array
    {
        return [
            'label' => $label,
            'href' => $node['url'] ?? '#',
            'active' => false,
            'module' => null,
            'open_in_new' => (bool) ($node['open_in_new'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolveDropdownNode(array $node, string $label, string $locale, array $modules): ?array
    {
        $children = [];

        foreach ($node['children'] ?? [] as $child) {
            if (! ($child['visible'] ?? true)) {
                continue;
            }

            $resolved = self::resolveNode($child, $locale, $modules);

            if ($resolved !== null) {
                $children[] = $resolved;
            }
        }

        if (empty($children)) {
            return null;
        }

        return [
            'label' => $label,
            'href' => '#',
            'active' => collect($children)->contains(fn ($c) => $c['active'] ?? false),
            'module' => null,
            'children' => $children,
        ];
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=NavLinkResolverTest`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/ui-ux-frontend-menus" ] || { echo ABORT; exit 1; }
git add app/Support/Cms/NavLinkResolver.php tests/Unit/Support/Cms/NavLinkResolverTest.php
git commit -m "feat(cms): extract NavLinkResolver as shared navbar link builder

Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>"
```

---

## Task 2: Refactor `Public\Navigation` to delegate to the resolver

**Files:**
- Modify: `app/View/Components/Public/Navigation.php`
- Regression guard (existing, do not edit): `tests/Feature/PublicSite/MenuRenderingTest.php`, `tests/Feature/Public/NavigationComponentTest.php`, `tests/Feature/PublicSite/NavbarVariantTest.php`

- [ ] **Step 1: Capture the green baseline**

Run: `php artisan test --filter="MenuRenderingTest|NavigationComponentTest|NavbarVariantTest"`
Expected: PASS. (These assert `navLinks` shape via `Navigation::render()` — they are the regression guard for this refactor.)

- [ ] **Step 2: Replace the body of `Navigation.php`**

Replace the entire file `app/View/Components/Public/Navigation.php` with (note: `resolveVariant()` stays; the `resolve*NavLinks/Node` private methods and the `cms_pages` early-return branch are removed — that logic now lives in `NavLinkResolver`):

```php
<?php

namespace App\View\Components\Public;

use App\Support\Cms\NavLinkResolver;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Arr;
use Illuminate\View\Component;
use Illuminate\View\View;

class Navigation extends Component
{
    public function render(): View
    {
        $locale = app()->getLocale();
        $modules = Settings::enabledModules();

        $contactNumbers = array_values(array_filter([
            Settings::get('org.phone_primary', Settings::get('org.phone')),
            Settings::get('org.phone_secondary'),
        ]));

        $socialLinks = Arr::where([
            'facebook' => Settings::get('org.social.facebook'),
            'instagram' => Settings::get('org.social.instagram'),
            'youtube' => Settings::get('org.social.youtube'),
            'x' => Settings::get('org.social.x'),
            'tiktok' => Settings::get('org.social.tiktok'),
        ], fn ($value) => filled($value));

        $theme = Theme::all();
        $paletteColors = Theme::colors();

        return view("components.public.navigation-{$this->resolveVariant()}", [
            'locale' => $locale,
            'supportedLocales' => Settings::supportedLocales(),
            'contactNumbers' => $contactNumbers,
            'supportEmail' => Settings::get('org.email'),
            'socialLinks' => $socialLinks,
            'topbarColor' => $paletteColors['topbar_background'],
            'logoUrl' => $theme['theme.logo.primary_path'] ?? asset('icons/logo.png'),
            'orgName' => Settings::get("org.name_{$locale}", Settings::get('org.name_en')),
            'navLinks' => NavLinkResolver::navbar($locale, $modules),
        ]);
    }

    /**
     * Resolve the navbar variant from theme settings, validated against
     * config/menu_variants.php. Falls back to 'classic' (or the first
     * configured key) when the stored value is missing from the catalog.
     */
    private function resolveVariant(): string
    {
        $variant = Theme::get('theme.navbar_variant', 'classic');
        $catalog = config('menu_variants', []);

        if (! array_key_exists($variant, $catalog)) {
            $variant = array_key_exists('classic', $catalog)
                ? 'classic'
                : (array_key_first($catalog) ?? 'classic');
        }

        return $variant;
    }
}
```

- [ ] **Step 3: Run the regression guard**

Run: `php artisan test --filter="MenuRenderingTest|NavigationComponentTest|NavbarVariantTest"`
Expected: PASS — identical results to Step 1. (If any fail, the extraction changed behaviour — diff against the original private methods.)

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/ui-ux-frontend-menus" ] || { echo ABORT; exit 1; }
git add app/View/Components/Public/Navigation.php
git commit -m "refactor(public-nav): delegate navbar links to NavLinkResolver

Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>"
```

---

## Task 3: Render the tenant's REAL navbar links in the Menu preview

**Files:**
- Modify: `app/Livewire/Superadmin/Tenants/TenantDetail.php` (add import; replace hardcoded `navLinks` in `loadMenuPane()`)

- [ ] **Step 1: Add the import**

In `app/Livewire/Superadmin/Tenants/TenantDetail.php`, add to the `use` block (after `use App\Support\Settings\Settings;`):

```php
use App\Support\Cms\NavLinkResolver;
```

- [ ] **Step 2: Replace the hardcoded navLinks in `loadMenuPane()`**

In `loadMenuPane()`, inside the `$this->tenant->run(function (): array { ... })` closure, replace the hardcoded `navLinks` array:

```php
                        'navLinks' => [
                            ['label' => 'Home',    'href' => '#', 'active' => false, 'module' => null],
                            ['label' => 'About',   'href' => '#', 'active' => false, 'module' => null],
                            ['label' => 'News',    'href' => '#', 'active' => false, 'module' => null],
                            ['label' => 'Members', 'href' => '#', 'active' => false, 'module' => null],
                            ['label' => 'Contact', 'href' => '#', 'active' => false, 'module' => null],
                        ],
```

with the real resolver call:

```php
                        'navLinks' => NavLinkResolver::navbar($locale, Settings::enabledModules()),
```

(`$locale` is already defined at the top of the closure. `Settings::enabledModules()` runs inside the tenant context, so module-gating reflects the tenant's actual enabled modules.)

- [ ] **Step 3: Verify no syntax/type regressions across the suite**

Run: `php artisan test --filter="NavLinkResolverTest|MenuRenderingTest|TenantDetailThemeTabTest|TenantDetailModulesTabTest"`
Expected: PASS. (The cross-DB `loadMenuPane()` round-trip itself is verified live in Task 5 per repo convention — the sibling tab tests deliberately do not exercise `$tenant->run()`.)

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/ui-ux-frontend-menus" ] || { echo ABORT; exit 1; }
git add app/Livewire/Superadmin/Tenants/TenantDetail.php
git commit -m "feat(superadmin): render tenant's real menu in navbar variant preview

Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>"
```

---

## Task 4: Menu picker UI — name separators, click-to-select, single Apply

**Files:**
- Modify: `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` (the `@if ($activeTab === 'menu')` block, currently ~lines 631–676)

No change to `selectMenuVariant()` (kept) or to `components/superadmin/menu-variant-preview.blade.php` (it already has no browser chrome — the mockup's chrome was illustrative only).

- [ ] **Step 1: Replace the Menu section block**

In `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`, replace the entire `@if ($activeTab === 'menu') ... @endif` block with:

```blade
    @if ($activeTab === 'menu')
        <div class="space-y-5">
            @if (session()->has('theme_error'))
                <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">{{ session('theme_error') }}</div>
            @endif

            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Public Navbar</h3>
                <p class="mt-2 text-xs text-gray-500">
                    Each style is a live render of this tenant's actual public navbar — logo, brand colours and real menu items. Click a style to select it, then Apply.
                </p>
            </div>

            <div x-data="{ selected: @js($menuVariant) }">
                <div class="space-y-6">
                    @foreach ($menuVariants as $slug => $variant)
                        <div wire:key="menu-variant-{{ $slug }}" class="cursor-pointer" @click="selected = '{{ $slug }}'">
                            <div class="mb-2 flex items-center gap-2">
                                <span class="text-sm font-semibold text-gray-200">{{ $variant['label'] ?? $slug }}</span>
                                @if ($menuVariant === $slug)
                                    <span class="inline-flex items-center gap-1.5 text-[11px] text-gray-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Current
                                    </span>
                                @endif
                                <span class="ml-auto text-[11px] font-semibold uppercase tracking-wide text-brand-primary" x-show="selected === '{{ $slug }}'">Selected</span>
                            </div>
                            <div class="overflow-hidden rounded-lg border transition" :class="selected === '{{ $slug }}' ? 'border-brand-primary ring-2 ring-brand-primary/30' : 'border-gray-700'">
                                @if (! empty($menuPreviewData))
                                    <x-superadmin.menu-variant-preview :slug="$slug" :payload="$menuPreviewData" />
                                @else
                                    <div class="aspect-[21/9] w-full bg-gradient-to-br from-gray-700 to-gray-800 flex items-center justify-center text-xs text-gray-500 uppercase tracking-wide">
                                        {{ $variant['label'] ?? $slug }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="sticky bottom-4 mt-6 flex items-center gap-4 rounded-lg border border-gray-800 bg-gray-900/95 px-5 py-3 backdrop-blur">
                    <p class="text-sm text-gray-400">
                        Selected: <span class="font-semibold text-gray-200" x-text="selected"></span>
                        <span x-show="selected === @js($menuVariant)" class="text-gray-500">— already applied</span>
                    </p>
                    <div class="ml-auto">
                        <button type="button"
                            x-on:click="$wire.selectMenuVariant(selected)"
                            x-bind:disabled="selected === @js($menuVariant)"
                            wire:loading.attr="disabled"
                            class="rounded-lg border border-brand-primary bg-brand-primary px-5 py-2 text-sm font-semibold text-white transition disabled:cursor-default disabled:opacity-40 enabled:hover:brightness-110">
                            Apply
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
```

- [ ] **Step 2: Verify the page compiles + renders the picker (no cross-DB)**

This renders the Menu section with a hand-built payload so it does not touch `$tenant->run()`. Add to `tests/Feature/Livewire/Superadmin/Tenants/TenantDetailThemeTabTest.php` is NOT appropriate (different concern) — instead verify manually in Step 3. As a compile check, run the full superadmin tab suite to ensure the blade has no Blade/PHP syntax error:

Run: `php artisan test --filter="TenantDetailThemeTabTest|TenantDetailModulesTabTest|TenantDetailMobileUiTabTest"`
Expected: PASS (the component still mounts/renders).

- [ ] **Step 3: Manual / live verification (cross-DB round-trip)**

Per repo convention the `$tenant->run()` path is verified live. On the dev server (or a deployed tenant):
1. `composer dev` (or ensure the app is served) and log in to the superadmin panel.
2. Open a tenant with CMS pages + a configured menu (e.g. NCDA) → **Menu** tab.
3. Confirm: each variant card shows the tenant's **real logo** and **real menu items** (not Home/About/News/Members/Contact placeholders); the applied variant shows the green **Current** marker; clicking another card moves the indigo ring + "Selected" tag and enables **Apply**; clicking **Apply** persists (page reflects the new Current; Apply disables).
4. Confirm a tenant with `cms_pages` disabled shows an empty navbar (no crash).

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/ui-ux-frontend-menus" ] || { echo ABORT; exit 1; }
git add resources/views/livewire/superadmin/tenants/tenant-detail.blade.php
git commit -m "feat(superadmin): name-separated navbar picker with single Apply

Co-Authored-By: Claude Opus 4.8 <noreply@anthropic.com>"
```

---

## Task 5: Final gates

- [ ] **Step 1: Lint**

Run: `vendor/bin/pint app/Support/Cms/NavLinkResolver.php app/View/Components/Public/Navigation.php app/Livewire/Superadmin/Tenants/TenantDetail.php`
Expected: clean (auto-fixes applied if any).

- [ ] **Step 2: Run the full relevant suite**

Run: `php artisan test --filter="NavLinkResolver|MenuRendering|Navigation|Navbar|TenantDetail"`
Expected: PASS (no regressions).

- [ ] **Step 3: Commit any pint fixes**

```bash
[ "$(git branch --show-current)" = "feature/ui-ux-frontend-menus" ] || { echo ABORT; exit 1; }
git add -p app/ ; git commit -m "style: pint" || echo "nothing to commit"
```

- [ ] **Step 4: Finish the branch**

Use superpowers:finishing-a-development-branch to decide merge/PR + worktree cleanup (the user asked to "clean after merge").

---

## Self-review notes

- **Spec coverage:** §3 resolver → Task 1; §3 Navigation delegation → Task 2; §4 real navLinks → Task 3; §5 click-select + single Apply → Task 4; §6 name separators / no subtext / no chrome → Task 4; §7 tests → Tasks 1–3. All covered.
- **No new overflow logic** on the public navbar (spec §6) — the preview renders the existing partials as-is. ✔
- **No `$selectedMenuVariant` PHP prop** — selection is Alpine-only; Apply calls the existing `selectMenuVariant($slug)` via `$wire`. The spec mentioned a prop; this plan supersedes it with the lower-churn Alpine approach (no behaviour difference). ✔
- **Type consistency:** `NavLinkResolver::navbar(string $locale, array $modules)` and `fromNodes(array, string, array)` are used identically in Tasks 1–3. Link shape `{label, href, active, module, children?}` matches the partials' expectations (unchanged from `Public\Navigation`). ✔
- **No API routes touched** → ApiEndpointDescriptionsSeeder sync N/A. ✔
