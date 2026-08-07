# Public Business Detail Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a public per-business detail page at `/businesses/{slug}` so visitors browsing the directory index can open an individual listing.

**Architecture:** A read-only page following the existing public-page pattern (`Public*Controller` + Blade extending `layouts.public`). A single-action controller route-model-binds the `BusinessListing` by `slug`, enforces the `active` status and the `business_directory.public_enabled` kill-switch, eager-loads relations, and renders a Blade view. The `Public\BusinessDirectory\Index` cards link to it.

**Tech Stack:** Laravel 12, Blade, Tailwind 4, PHPUnit.

**Branch:** `feature/public-business-detail`

**Worktree:** This plan runs in its own git worktree off `main`. Create it with the `superpowers:using-git-worktrees` skill before starting.

---

### Task 0: Confirm field-value model shape

**Files:**
- Inspect only: `app/Models/BusinessListingFieldValue.php`, `app/Models/BusinessListingFieldDefinition.php`, `app/Livewire/User/BusinessListing/Form.php`

- [ ] **Step 1: Record the column names**

Read the two models and note: the `BusinessListingFieldValue` columns (the foreign key to the definition, and the stored value column), and the `BusinessListingFieldDefinition` columns (label fields `label_en`/`label_ne`, the `type`, and any `public_visible` flag). Confirm the relation name from `BusinessListingFieldValue` back to its definition. Use these exact names in Task 3's view. The member-facing `User\BusinessListing\Form` already renders these fields — copy its rendering logic for parity.

There is no commit for this task — it is inspection only.

---

### Task 1: Failing controller test

**Files:**
- Test: `tests/Feature/BusinessDirectory/PublicBusinessShowTest.php` (create)

- [ ] **Step 1: Write the failing test**

Harness modelled on `tests/Feature/Admin/BusinessDirectory/IndexTest.php` (reference fixtures + factory) and `tests/Feature/Web/PublicNavigationTest.php` (HTTP + settings). Module state is enabled via `App\Services\Modules\ModuleStateService::setInstalled` (CLAUDE.md: the canonical module-install path).

```php
<?php

namespace Tests\Feature\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Services\Modules\ModuleStateService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class PublicBusinessShowTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);

        app(ModuleStateService::class)->setInstalled('business_directory', true);
        Settings::flushCache();
    }

    public function test_active_listing_renders(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.business-directory.show', $listing))
            ->assertOk()
            ->assertSee('Everest Store', false);
    }

    public function test_pending_listing_returns_404(): void
    {
        $listing = BusinessListing::factory()->pending()->create();

        $this->get(route('public.business-directory.show', $listing))->assertNotFound();
    }

    public function test_public_disabled_returns_404(): void
    {
        $listing = BusinessListing::factory()->create();
        AppSetting::query()->updateOrCreate(
            ['key' => 'business_directory'],
            ['value_json' => ['public_enabled' => false]],
        );
        Settings::flushCache();

        $this->get(route('public.business-directory.show', $listing))->assertNotFound();
    }
}
```

> If `BusinessListingFactory` does not auto-create a `slug`, add `'slug' => \Illuminate\Support\Str::slug($attributes['business_name'] ?? 'biz').'-'.uniqid()` to the `create([...])` calls, or generate the slug in the model's `creating` hook — confirm during Task 2.
> The `business_directory` settings key shape in `test_public_disabled_returns_404` must match how `App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController` reads `public_enabled`. Open that controller, copy the exact read, and adjust the `AppSetting` write here to match.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=PublicBusinessShowTest`
Expected: FAIL — route `public.business-directory.show` is not defined.

---

### Task 2: Route + controller

**Files:**
- Create: `app/Http/Controllers/Web/PublicBusinessShowController.php`
- Modify: `routes/tenant-web.php` (the `module:business_directory` public group, ~line 185-188)

- [ ] **Step 1: Add the route**

In `routes/tenant-web.php`, inside the existing public business directory group, after the `/businesses` index route, add:

```php
    Route::get('/businesses/{listing:slug}', \App\Http\Controllers\Web\PublicBusinessShowController::class)
        ->name('public.business-directory.show');
```

- [ ] **Step 2: Write the controller**

`app/Http/Controllers/Web/PublicBusinessShowController.php`:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessListing;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

class PublicBusinessShowController extends Controller
{
    public function __invoke(BusinessListing $listing): View
    {
        abort_unless($listing->isActive(), Response::HTTP_NOT_FOUND);

        $directory = Settings::getArray('business_directory', []);
        if (array_key_exists('public_enabled', $directory) && $directory['public_enabled'] === false) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $listing->load([
            'category',
            'province',
            'district',
            'localLevel',
            'fieldValues',
        ]);

        return view('public.businesses.show', ['listing' => $listing]);
    }
}
```

> Verify `Settings::getArray('business_directory', [])` returns the same array the API controller checks. If the API reads the kill-switch differently (e.g. a flat `business_directory.public_enabled` key via `Settings::get(...)`), match that read instead. Also eager-load the field-value→definition relation using the exact relation name found in Task 0.

- [ ] **Step 3: Run test to verify status checks pass**

Run: `php artisan test --filter=PublicBusinessShowTest`
Expected: `test_pending_listing_returns_404` and `test_public_disabled_returns_404` PASS. `test_active_listing_renders` still FAILS — the view does not exist yet.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-business-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add routes/tenant-web.php app/Http/Controllers/Web/PublicBusinessShowController.php tests/Feature/BusinessDirectory/PublicBusinessShowTest.php
git commit -m "feat(business-directory): add public business show route + controller"
```

---

### Task 3: The detail view

**Files:**
- Create: `resources/views/public/businesses/show.blade.php`

- [ ] **Step 1: Write the view**

Follow the styling conventions in `resources/views/public/members.blade.php` — `@extends('layouts.public')`, theme tokens (`text-text`, `text-text-muted`, `border-border`, `brand-primary`), the `card` class, sharp edges. Replace the dynamic-fields block with the exact column/relation names recorded in Task 0.

```blade
@extends('layouts.public')

@section('title', $listing->business_name)

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 space-y-6">
    <a href="{{ route('public.business-directory.index') }}" class="text-sm font-semibold text-brand-primary">&larr; {{ __('business_directory.public.back_to_directory') }}</a>

    <article class="card border border-border p-6 space-y-5">
        @if ($listing->category)
            <div class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ $listing->category->name_en }}</div>
        @endif
        <h1 class="text-2xl font-bold text-text">{{ $listing->business_name }}</h1>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
            @if ($listing->phone_primary)
                <div><dt class="text-text-muted">{{ __('business_directory.public.phone') }}</dt><dd class="text-text">{{ $listing->phone_primary }}</dd></div>
            @endif
            @if ($listing->province)
                <div><dt class="text-text-muted">{{ __('business_directory.public.province') }}</dt><dd class="text-text">{{ $listing->province->name_en }}</dd></div>
            @endif
            @if ($listing->district)
                <div><dt class="text-text-muted">{{ __('business_directory.public.district') }}</dt><dd class="text-text">{{ $listing->district->name_en }}</dd></div>
            @endif
            @if ($listing->localLevel)
                <div><dt class="text-text-muted">{{ __('business_directory.public.local_level') }}</dt><dd class="text-text">{{ $listing->localLevel->name_en }}</dd></div>
            @endif
        </dl>

        {{-- Dynamic custom fields. Replace `definition`, `label_en`, `value`
             with the exact relation/column names from Task 0. Skip any
             definition flagged non-public. --}}
        @if ($listing->fieldValues->isNotEmpty())
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm border-t border-border pt-5">
                @foreach ($listing->fieldValues as $fieldValue)
                    @php $value = $fieldValue->value; @endphp
                    @if (filled($value))
                        <div>
                            <dt class="text-text-muted">{{ $fieldValue->definition?->label_en }}</dt>
                            <dd class="text-text">{{ is_array($value) ? implode(', ', $value) : $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        @endif

        @if ($listing->gps_lat && $listing->gps_lng)
            <div class="border-t border-border pt-5">
                <a href="https://www.google.com/maps/search/?api=1&query={{ $listing->gps_lat }},{{ $listing->gps_lng }}"
                   target="_blank" rel="noopener"
                   class="text-sm font-semibold text-brand-primary">{{ __('business_directory.public.view_on_map') }}</a>
            </div>
        @endif
    </article>
</div>
@endsection
```

- [ ] **Step 2: Add the translation strings**

In `lang/en/business_directory.php`, add a `'public'` sub-array (create it if absent):

```php
    'public' => [
        'back_to_directory' => 'Back to directory',
        'phone' => 'Phone',
        'province' => 'Province',
        'district' => 'District',
        'local_level' => 'Local level',
        'view_on_map' => 'View on map',
    ],
```

Add the Nepali equivalents to `lang/ne/business_directory.php`:

```php
    'public' => [
        'back_to_directory' => 'निर्देशिकामा फर्कनुहोस्',
        'phone' => 'फोन',
        'province' => 'प्रदेश',
        'district' => 'जिल्ला',
        'local_level' => 'स्थानीय तह',
        'view_on_map' => 'नक्सामा हेर्नुहोस्',
    ],
```

- [ ] **Step 3: Run test to verify it passes**

Run: `php artisan test --filter=PublicBusinessShowTest`
Expected: all three tests PASS.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-business-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add resources/views/public/businesses/show.blade.php lang/en/business_directory.php lang/ne/business_directory.php
git commit -m "feat(business-directory): add public business detail view"
```

---

### Task 4: Link from the directory index

**Files:**
- Modify: `resources/views/livewire/public/business-directory/index.blade.php` (the `@foreach ($listings as $listing)` card loop, ~line 55)

- [ ] **Step 1: Write a failing test for the link**

Add to `tests/Feature/BusinessDirectory/PublicBusinessShowTest.php`:

```php
    public function test_directory_index_links_to_detail_page(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.business-directory.index'))
            ->assertOk()
            ->assertSee(route('public.business-directory.show', $listing), false);
    }
```

Run: `php artisan test --filter=test_directory_index_links_to_detail_page`
Expected: FAIL — the index does not render the detail URL.

- [ ] **Step 2: Make the card a link**

In the `@foreach ($listings as $listing)` loop, wrap the listing card's clickable region in:

```blade
<a href="{{ route('public.business-directory.show', $listing) }}" class="block">
    {{-- existing card markup --}}
</a>
```

Keep all existing card classes/markup inside the anchor. Do not wrap interactive filter controls.

- [ ] **Step 3: Run test to verify it passes**

Run: `php artisan test --filter=PublicBusinessShowTest`
Expected: all tests PASS.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-business-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add resources/views/livewire/public/business-directory/index.blade.php tests/Feature/BusinessDirectory/PublicBusinessShowTest.php
git commit -m "feat(business-directory): link directory index cards to detail page"
```

---

### Task 5: Full test run

- [ ] **Step 1: Run the suite**

Run: `composer test`
Expected: PASS. Fix any failure before opening a PR.

---

## Self-Review

- **Spec coverage:** Branch 1 — public business detail route, controller with status + kill-switch 404s, view, index linking, and the four spec tests (active 200, pending 404, module-off 404 via middleware, public-disabled 404) are all covered. The module-off case is enforced by the `module:business_directory` route group; the controller test enables the module, and the middleware's own 404 behaviour is already covered by `CheckModuleEnabled` tests.
- **Placeholders:** none. Task 0 resolves the field-value column names before they are used in Task 3.
- **Type consistency:** `public.business-directory.show` route name, `BusinessListing::isActive()`, and `business_directory` module key are used consistently across controller, routes, tests, and the index link.
