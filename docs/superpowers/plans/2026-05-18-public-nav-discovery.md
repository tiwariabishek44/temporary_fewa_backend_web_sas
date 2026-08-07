# Public Nav Discovery Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Surface the already-built Business Directory, Professionals, and Recalls public pages in the public navigation menu so visitors can find them.

**Architecture:** The public nav is built by the `App\View\Components\Public\Navigation` view component, which assembles a `$allNavLinks` array, filters it by enabled modules, applies the saved `cms.menu_config` ordering, and renders `components.public.navigation`. We add three entries to `$allNavLinks`, register their keys in `navKeyFromRoute()`, and add bilingual labels.

**Tech Stack:** Laravel 12, Blade, PHPUnit.

**Branch:** `feature/public-nav-discovery`

**Worktree:** This plan runs in its own git worktree off `main`. Create it with the `superpowers:using-git-worktrees` skill before starting.

---

### Task 1: Add bilingual nav labels

**Files:**
- Modify: `lang/en/nav.php` (the `'public'` sub-array)
- Modify: `lang/ne/nav.php` (the `'public'` sub-array)

- [ ] **Step 1: Add English labels**

In `lang/en/nav.php`, inside the `'public' => [ ... ]` array, after the `'downloads' => 'Downloads',` line add:

```php
        'business_directory' => 'Business Directory',
        'professionals' => 'Professionals',
        'recalls' => 'Recalls',
```

- [ ] **Step 2: Add Nepali labels**

In `lang/ne/nav.php`, inside the `'public' => [ ... ]` array, in the same relative position add:

```php
        'business_directory' => 'व्यवसाय निर्देशिका',
        'professionals' => 'पेसाकर्मीहरू',
        'recalls' => 'रिकल सूचना',
```

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-nav-discovery" ] || { echo "ABORT: wrong branch"; exit 1; }
git add lang/en/nav.php lang/ne/nav.php
git commit -m "i18n(nav): add business directory, professionals, recalls labels"
```

---

### Task 2: Write the failing nav test

**Files:**
- Test: `tests/Feature/Web/PublicNavDiscoveryTest.php` (create)

- [ ] **Step 1: Write the failing test**

This test follows the harness in `tests/Feature/Web/PublicNavigationTest.php`. It enables the three modules on the test tenant and asserts the nav links render on the public home page. Module state is set through `App\Services\Modules\ModuleStateService::setInstalled` (CLAUDE.md: all module install transitions go through this service). If the service signature differs, inspect `tests/Feature/Modules/BusinessDirectoryInstallTest.php` for the current call shape and adapt.

```php
<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Services\Modules\ModuleStateService;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class PublicNavDiscoveryTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Settings::flushCache();
        Theme::clear();
        AppSetting::query()->updateOrCreate(['key' => 'org.name_en'], ['value_string' => 'Fewa OMS']);
    }

    private function enableModules(array $keys): void
    {
        $service = app(ModuleStateService::class);
        foreach ($keys as $key) {
            $service->setInstalled($key, true);
        }
        Settings::flushCache();
    }

    public function test_nav_shows_directory_links_when_modules_enabled(): void
    {
        $this->enableModules(['business_directory', 'professionals', 'recall_reporting']);

        $this->get('/')
            ->assertOk()
            ->assertSee(__('nav.public.business_directory'), false)
            ->assertSee(__('nav.public.professionals'), false)
            ->assertSee(__('nav.public.recalls'), false);
    }

    public function test_nav_hides_directory_links_when_modules_disabled(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee(__('nav.public.business_directory'), false)
            ->assertDontSee(__('nav.public.professionals'), false)
            ->assertDontSee(__('nav.public.recalls'), false);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=PublicNavDiscoveryTest`
Expected: `test_nav_shows_directory_links_when_modules_enabled` FAILS (links not in `$allNavLinks` yet). `test_nav_hides...` may already pass.

---

### Task 3: Add the three nav entries

**Files:**
- Modify: `app/View/Components/Public/Navigation.php`

- [ ] **Step 1: Register the route keys**

In `navKeyFromRoute()`, add three entries to the `$map` array, after `'public.downloads' => 'downloads',`:

```php
            'public.business-directory.index' => 'businesses',
            'public.professionals.index' => 'professionals',
            'public.recalls.index' => 'recalls',
```

- [ ] **Step 2: Add the nav links**

In `render()`, inside the `$allNavLinks` array, after the `downloads` entry (`'position' => 75`) and before the `contact` entry, add:

```php
            ['label' => __('nav.public.business_directory'), 'href' => route('public.business-directory.index'), 'active' => request()->routeIs('public.business-directory.*'), 'module' => 'business_directory', 'position' => 80],
            ['label' => __('nav.public.professionals'), 'href' => route('public.professionals.index'), 'active' => request()->routeIs('public.professionals.*'), 'module' => 'professionals', 'position' => 82],
            ['label' => __('nav.public.recalls'), 'href' => route('public.recalls.index'), 'active' => request()->routeIs('public.recalls.*'), 'module' => 'recall_reporting', 'position' => 84],
```

The existing `->filter(fn (array $item) => empty($item['module']) || ($modules[$item['module']] ?? false))` line already hides links whose module is disabled — no extra gating code needed.

- [ ] **Step 3: Run the test to verify it passes**

Run: `php artisan test --filter=PublicNavDiscoveryTest`
Expected: both tests PASS.

- [ ] **Step 4: Run the existing nav suite to check for regressions**

Run: `php artisan test --filter=PublicNavigationTest`
Expected: PASS (no regressions).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-nav-discovery" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/View/Components/Public/Navigation.php tests/Feature/Web/PublicNavDiscoveryTest.php
git commit -m "feat(nav): surface business directory, professionals, recalls in public nav"
```

---

### Task 4: Verify menu-config editor compatibility

**Files:**
- Inspect only: the admin CMS menu-config editor (search: `cms.menu_config`)

- [ ] **Step 1: Check whether the menu-config editor hardcodes a key list**

Run: `grep -rln "menu_config" app/Livewire app/Http resources/views`
Open the editor component. If it builds its editable rows from a **hardcoded** key list (rather than reading the live nav links), add `businesses`, `professionals`, `recalls` to that list so admins can reorder/hide them. If it derives keys dynamically, no change is needed.

- [ ] **Step 2: Commit only if a change was required**

```bash
[ "$(git branch --show-current)" = "feature/public-nav-discovery" ] || { echo "ABORT: wrong branch"; exit 1; }
git add <the menu-config editor file>
git commit -m "feat(cms): allow new directory nav keys in menu config editor"
```

If no change was needed, skip this commit.

---

### Task 5: Full test run

- [ ] **Step 1: Run the suite**

Run: `composer test`
Expected: PASS. Investigate and fix any failure before opening a PR.

---

## Self-Review

- **Spec coverage:** Branch 3 of the spec (nav discovery) — all three links + `navKeyFromRoute` keys + bilingual labels + module-gating tests are covered.
- **Placeholders:** none — Task 4's "the menu-config editor file" is resolved by the grep in Step 1, not a placeholder.
- **Type consistency:** module keys `business_directory` / `professionals` / `recall_reporting` match the route middleware groups in `routes/tenant-web.php`.
