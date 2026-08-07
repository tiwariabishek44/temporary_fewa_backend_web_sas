# Business Directory Web Overhaul — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle the Business Directory web form to the standard admin design system, replace location number-inputs with cascading dropdowns, make business category compulsory, seed three categories, and expose category over the API.

**Architecture:** The create/edit form is a shared blade component (`listing-form-fields.blade.php`) used by both the admin create page and the user self-serve form. Restyling and extending it once fixes both. Category becomes required in validation only — the `business_listings.category_id` column stays nullable (existing rows untouched). Location dropdowns self-query inside the component; the parent Livewire components clear dependent fields via `updated*` hooks.

**Tech Stack:** Laravel 12, Livewire 3, Tailwind CSS 4, PHPUnit, MySQL (test DB `lak_100`).

**Scope:** Web (`web/`) only. The ncda Flutter app is covered by a separate plan.

**Branch:** Create `feature/business-directory-ui-overhaul` before Task 1. Per the global git rule, verify the branch in the same shell invocation as every commit:
```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
```

**Test command:** `php artisan test --filter=<TestClass>` from `web/`.

---

### Task 0: Create the feature branch

- [ ] **Step 1: Branch off the current branch**

Run (from `web/`):
```bash
git switch -c feature/business-directory-ui-overhaul
git branch --show-current
```
Expected: prints `feature/business-directory-ui-overhaul`.

---

### Task 1: Add missing form label translation keys

**Why:** `listing-form-fields.blade.php` references `business_directory.member.field_business_name`, `field_phone_primary`, `field_province`, `field_district`, `field_local_level`, `field_gps_lat`, `field_gps_lng` — none of which exist in the lang files, so the form currently renders raw key strings. (`field_category` and `category_none` already exist.)

**Files:**
- Modify: `web/lang/en/business_directory.php`
- Modify: `web/lang/ne/business_directory.php`

- [ ] **Step 1: Add the keys to the English `member` section**

In `web/lang/en/business_directory.php`, replace the `'member'` array (currently lines 156-159) with:

```php
    'member' => [
        'field_category' => 'Category',
        'category_none' => 'Select a category…',
        'field_business_name' => 'Business name',
        'field_phone_primary' => 'Primary phone',
        'field_province' => 'Province',
        'field_district' => 'District',
        'field_local_level' => 'Local level',
        'field_gps_lat' => 'GPS latitude',
        'field_gps_lng' => 'GPS longitude',
        'select_province' => 'Select province…',
        'select_district' => 'Select district…',
        'select_local_level' => 'Select local level…',
    ],
```

- [ ] **Step 2: Add the same keys to the Nepali file**

Open `web/lang/ne/business_directory.php`, find its `'member'` array, and ensure it contains these keys (translate values to Nepali):

```php
    'member' => [
        'field_category' => 'श्रेणी',
        'category_none' => 'श्रेणी छान्नुहोस्…',
        'field_business_name' => 'व्यवसायको नाम',
        'field_phone_primary' => 'प्राथमिक फोन',
        'field_province' => 'प्रदेश',
        'field_district' => 'जिल्ला',
        'field_local_level' => 'स्थानीय तह',
        'field_gps_lat' => 'GPS अक्षांश',
        'field_gps_lng' => 'GPS देशान्तर',
        'select_province' => 'प्रदेश छान्नुहोस्…',
        'select_district' => 'जिल्ला छान्नुहोस्…',
        'select_local_level' => 'स्थानीय तह छान्नुहोस्…',
    ],
```

If the Nepali file has no `'member'` array yet, add it alongside the others. Preserve any keys already present in that array.

- [ ] **Step 3: Verify PHP parses both files**

Run:
```bash
php -l lang/en/business_directory.php && php -l lang/ne/business_directory.php
```
Expected: `No syntax errors detected` for both.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add lang/en/business_directory.php lang/ne/business_directory.php
git commit -m "feat(business-directory): add missing form label translations"
```

---

### Task 2: Seed default business categories on module install

**Why:** Every tenant with the module enabled should get Retail / Suppliers / Manufacturer. The field-definitions seeder pattern (`SeedDefaultFieldDefinitions` + `SeedBusinessDirectoryDefaultsOnInstall` listener) is the template.

**Files:**
- Create: `web/app/Services/BusinessDirectory/SeedDefaultCategories.php`
- Modify: `web/app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php`
- Test: `web/tests/Unit/Services/BusinessDirectory/SeedDefaultCategoriesTest.php`

- [ ] **Step 1: Write the failing test**

Create `web/tests/Unit/Services/BusinessDirectory/SeedDefaultCategoriesTest.php`:

```php
<?php

namespace Tests\Unit\Services\BusinessDirectory;

use App\Models\BusinessCategory;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SeedDefaultCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_seeds_three_active_categories(): void
    {
        (new SeedDefaultCategories)->run();

        $this->assertSame(3, BusinessCategory::query()->count());
        foreach (['Retail', 'Suppliers', 'Manufacturer'] as $name) {
            $cat = BusinessCategory::query()->where('name_en', $name)->first();
            $this->assertNotNull($cat, "Missing category {$name}");
            $this->assertTrue($cat->is_active);
            $this->assertNotEmpty($cat->slug);
        }
    }

    public function test_run_is_idempotent(): void
    {
        (new SeedDefaultCategories)->run();
        (new SeedDefaultCategories)->run();

        $this->assertSame(3, BusinessCategory::query()->count());
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=SeedDefaultCategoriesTest`
Expected: FAIL — `Class "App\Services\BusinessDirectory\SeedDefaultCategories" not found`.

- [ ] **Step 3: Create the service**

Create `web/app/Services/BusinessDirectory/SeedDefaultCategories.php`:

```php
<?php

namespace App\Services\BusinessDirectory;

use App\Models\BusinessCategory;

/**
 * Seeds the default business categories for the directory.
 *
 * Idempotent: matched by `slug` via updateOrCreate, so re-installs and
 * re-fires are safe. Intended to run inside a tenancy() context so the
 * writes land in the tenant DB.
 */
final class SeedDefaultCategories
{
    public function run(): void
    {
        foreach ($this->categories() as $row) {
            BusinessCategory::query()->updateOrCreate(
                ['slug' => $row['slug']],
                $row,
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categories(): array
    {
        return [
            ['slug' => 'retail',       'name_en' => 'Retail',       'name_ne' => 'खुद्रा',          'is_active' => true],
            ['slug' => 'suppliers',    'name_en' => 'Suppliers',    'name_ne' => 'आपूर्तिकर्ता',   'is_active' => true],
            ['slug' => 'manufacturer', 'name_en' => 'Manufacturer', 'name_ne' => 'उत्पादक',        'is_active' => true],
        ];
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=SeedDefaultCategoriesTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Wire the service into the install listener**

In `web/app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php`, add the import and call. Replace the file body with:

```php
<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use App\Services\BusinessDirectory\SeedDefaultFieldDefinitions;

/**
 * On install of the `business_directory` module, seed the default
 * custom-field definitions and the default categories into the tenant DB.
 *
 * Idempotent: both seeders use updateOrCreate, so re-installs and
 * re-fires are safe.
 */
class SeedBusinessDirectoryDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'business_directory' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(SeedDefaultFieldDefinitions::class)->run();
            app(SeedDefaultCategories::class)->run();
        });
    }
}
```

- [ ] **Step 6: Re-run the test and commit**

Run: `php artisan test --filter=SeedDefaultCategoriesTest`
Expected: PASS.

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Services/BusinessDirectory/SeedDefaultCategories.php app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php tests/Unit/Services/BusinessDirectory/SeedDefaultCategoriesTest.php
git commit -m "feat(business-directory): seed default categories on module install"
```

---

### Task 3: Restyle and extend the shared form component

**Why:** The component uses legacy DaisyUI classes and renders location as number inputs with no category field. This task rewrites it with standard design tokens, a required category select, and cascading location dropdowns, and updates the two caller blades to pass the new props.

**Files:**
- Modify (full rewrite): `web/resources/views/components/business-directory/listing-form-fields.blade.php`
- Modify: `web/resources/views/livewire/admin/business-directory/create.blade.php`
- Modify: `web/resources/views/livewire/user/business-listing/form.blade.php`

This is a presentation task — no unit test. Verification is by existing tests still passing (Task 4 and 5 add behaviour tests) and the syntax check below.

- [ ] **Step 1: Rewrite the form component**

Replace the entire contents of `web/resources/views/components/business-directory/listing-form-fields.blade.php` with:

```blade
@props([
    'locationDepth' => 'district',
    'gpsEnabled' => false,
    'definitions' => null,
    'provinceId' => null,
    'districtId' => null,
])

@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1';
    $errorClass = 'text-status-danger text-sm mt-1';
    $isNe = app()->getLocale() === 'ne';

    $categories = \App\Models\BusinessCategory::query()
        ->where('is_active', true)->orderBy('name_en')->get();
    $provinces = \App\Models\Province::query()
        ->where('is_active', true)->orderBy('name_en')->get();
    $districts = $provinceId
        ? \App\Models\District::query()->where('province_id', $provinceId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();
    $localLevels = $districtId
        ? \App\Models\LocalLevel::query()->where('district_id', $districtId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();
@endphp

<div class="space-y-4">
    {{-- Category (required) --}}
    <div>
        <label class="{{ $labelClass }}" for="category_id">
            {{ __('business_directory.member.field_category') }}
            <span class="text-status-danger">*</span>
        </label>
        <select id="category_id" class="{{ $inputClass }}" wire:model="category_id" data-testid="category-select">
            <option value="">{{ __('business_directory.member.category_none') }}</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $isNe && $cat->name_ne ? $cat->name_ne : $cat->name_en }}</option>
            @endforeach
        </select>
        @error('category_id')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Business name --}}
    <div>
        <label class="{{ $labelClass }}" for="business_name">
            {{ __('business_directory.member.field_business_name') }}
            <span class="text-status-danger">*</span>
        </label>
        <input id="business_name" type="text" class="{{ $inputClass }}"
            wire:model.defer="business_name" maxlength="160" />
        @error('business_name')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Primary phone --}}
    <div>
        <label class="{{ $labelClass }}" for="phone_primary">
            {{ __('business_directory.member.field_phone_primary') }}
            <span class="text-status-danger">*</span>
        </label>
        <input id="phone_primary" type="tel" class="{{ $inputClass }}"
            wire:model.defer="phone_primary" maxlength="32" />
        @error('phone_primary')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Location cascade --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
            <label class="{{ $labelClass }}" for="province_id">
                {{ __('business_directory.member.field_province') }}
                <span class="text-status-danger">*</span>
            </label>
            <select id="province_id" class="{{ $inputClass }}"
                wire:model.live="province_id" data-testid="province-select">
                <option value="">{{ __('business_directory.member.select_province') }}</option>
                @foreach ($provinces as $province)
                    <option value="{{ $province->id }}">{{ $isNe && $province->name_ne ? $province->name_ne : $province->name_en }}</option>
                @endforeach
            </select>
            @error('province_id')
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
        </div>

        @if ($locationDepth === 'district' || $locationDepth === 'local_level')
            <div>
                <label class="{{ $labelClass }}" for="district_id">
                    {{ __('business_directory.member.field_district') }}
                    <span class="text-status-danger">*</span>
                </label>
                <select id="district_id" class="{{ $inputClass }} disabled:cursor-not-allowed disabled:opacity-60"
                    wire:model.live="district_id" data-testid="district-select"
                    @disabled(! $provinceId)>
                    <option value="">{{ __('business_directory.member.select_district') }}</option>
                    @foreach ($districts as $district)
                        <option value="{{ $district->id }}">{{ $isNe && $district->name_ne ? $district->name_ne : $district->name_en }}</option>
                    @endforeach
                </select>
                @error('district_id')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if ($locationDepth === 'local_level')
            <div>
                <label class="{{ $labelClass }}" for="local_level_id">
                    {{ __('business_directory.member.field_local_level') }}
                    <span class="text-status-danger">*</span>
                </label>
                <select id="local_level_id" class="{{ $inputClass }} disabled:cursor-not-allowed disabled:opacity-60"
                    wire:model.defer="local_level_id" data-testid="local-level-select"
                    @disabled(! $districtId)>
                    <option value="">{{ __('business_directory.member.select_local_level') }}</option>
                    @foreach ($localLevels as $localLevel)
                        <option value="{{ $localLevel->id }}">{{ $isNe && $localLevel->name_ne ? $localLevel->name_ne : $localLevel->name_en }}</option>
                    @endforeach
                </select>
                @error('local_level_id')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        @endif
    </div>

    @if ($gpsEnabled)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="{{ $labelClass }}" for="gps_lat">
                    {{ __('business_directory.member.field_gps_lat') }}
                </label>
                <input id="gps_lat" type="text" class="{{ $inputClass }}" wire:model.defer="gps_lat" />
                @error('gps_lat')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="{{ $labelClass }}" for="gps_lng">
                    {{ __('business_directory.member.field_gps_lng') }}
                </label>
                <input id="gps_lng" type="text" class="{{ $inputClass }}" wire:model.defer="gps_lng" />
                @error('gps_lng')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        </div>
    @endif

    {{-- Dynamic field definitions --}}
    @foreach ($definitions ?? [] as $def)
        <div>
            <label class="{{ $labelClass }}" for="field-{{ $def->id }}">
                {{ $isNe && $def->label_ne ? $def->label_ne : $def->label_en }}
                @if ($def->is_required)
                    <span class="text-status-danger">*</span>
                @endif
            </label>

            @switch($def->type)
                @case(\App\Models\BusinessListingFieldDefinition::TYPE_TEXTAREA)
                    <textarea id="field-{{ $def->id }}" class="{{ $inputClass }} min-h-[88px]"
                        wire:model.defer="fieldValues.{{ $def->id }}"></textarea>
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_NUMBER)
                    <input id="field-{{ $def->id }}" type="number" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_EMAIL)
                    <input id="field-{{ $def->id }}" type="email" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_URL)
                    <input id="field-{{ $def->id }}" type="url" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_PHONE)
                    <input id="field-{{ $def->id }}" type="tel" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_SELECT)
                    <select id="field-{{ $def->id }}" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}">
                        <option value="">—</option>
                        @foreach ((array) ($def->options_json ?? []) as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                    @break

                @case(\App\Models\BusinessListingFieldDefinition::TYPE_IMAGE)
                    <input id="field-{{ $def->id }}" type="file" accept="image/*"
                        class="{{ $inputClass }}"
                        wire:model="fieldImages.{{ $def->id }}" />
                    @break

                @default
                    <input id="field-{{ $def->id }}" type="text" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
            @endswitch

            @error('fieldValues.' . $def->id)
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
            @error('fieldImages.' . $def->id)
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
        </div>
    @endforeach
</div>
```

- [ ] **Step 2: Update the admin create blade to pass the new props and restyle its own controls**

Replace the entire contents of `web/resources/views/livewire/admin/business-directory/create.blade.php` with:

```blade
@section('title', __('business_directory.admin.create_title'))

<div class="space-y-6 p-4 max-w-3xl">
    <div>
        <h1 class="text-xl font-semibold text-text">{{ __('business_directory.admin.create_title') }}</h1>
        <p class="text-sm text-text-muted">{{ __('business_directory.admin.create_subtitle') }}</p>
    </div>

    <form wire:submit.prevent="submit" class="space-y-4 border border-border bg-white p-6">
        {{-- Owner picker --}}
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1" for="userId">
                {{ __('business_directory.admin.create_owner_label') }}
            </label>
            <select id="userId" wire:model.live="userId"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    data-testid="owner-picker">
                <option value="">{{ __('business_directory.admin.create_owner_placeholder') }}</option>
                @foreach ($eligibleUsers as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}</option>
                @endforeach
            </select>
            <p class="text-xs text-text-muted mt-1">{{ __('business_directory.admin.create_owner_help') }}</p>
            @if ($eligibleUsers->isEmpty())
                <p class="text-sm text-text-muted mt-2">{{ __('business_directory.admin.create_no_eligible_users') }}</p>
            @endif
            @error('userId')
                <p class="text-status-danger text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        <x-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions"
            :provinceId="$province_id"
            :districtId="$district_id" />

        <div class="flex justify-end">
            <button type="submit"
                    class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                    data-testid="submit-create">
                {{ __('business_directory.admin.create_button') }}
            </button>
        </div>
    </form>
</div>
```

- [ ] **Step 3: Update the user form blade to pass the new props and restyle its own controls**

Replace the entire contents of `web/resources/views/livewire/user/business-listing/form.blade.php` with:

```blade
@php($titleKey = $listing
    ? ($readonly ? 'business_directory.member.title_unlisted' : 'business_directory.member.title_existing')
    : 'business_directory.member.title_empty')

@section('title', __($titleKey))

<div class="p-4 max-w-3xl space-y-6">
    @if (session('status'))
        <div class="border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    {{-- State banner --}}
    @if ($listing)
        @if ($listing->isPending())
            <div class="border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <strong>{{ __('business_directory.member.banner_pending_title') }}</strong>
                <p>{{ __('business_directory.member.banner_pending_body') }}</p>
            </div>
        @elseif ($listing->isRejected())
            <div class="border-l-4 border-rose-500 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <strong>{{ __('business_directory.member.banner_rejected_title') }}</strong>
                <p>{{ $listing->reject_reason ?: __('business_directory.member.banner_rejected_default_reason') }}</p>
            </div>
        @elseif ($listing->isUnlisted())
            <div class="border-l-4 border-slate-500 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                <strong>{{ __('business_directory.member.banner_unlisted_title') }}</strong>
                <p>{{ $listing->unlist_reason ?: __('business_directory.member.banner_unlisted_default_reason') }}</p>
            </div>
        @elseif ($listing->isActive())
            <div class="border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                <strong>{{ __('business_directory.member.banner_active_title') }}</strong>
                <p>{{ __('business_directory.member.banner_active_body') }}</p>
            </div>
        @endif
    @endif

    <form wire:submit.prevent="submit" class="space-y-4 border border-border bg-white p-6">
        <fieldset @disabled($readonly) class="space-y-4">
            <x-business-directory.listing-form-fields
                :locationDepth="$locationDepth"
                :gpsEnabled="$gpsEnabled"
                :definitions="$definitions"
                :provinceId="$province_id"
                :districtId="$district_id" />
        </fieldset>

        @unless ($readonly)
            <div class="flex justify-end">
                <button type="submit"
                        class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90">
                    @if ($listing === null)
                        {{ __('business_directory.member.action_submit') }}
                    @elseif ($listing->isRejected())
                        {{ __('business_directory.member.action_resubmit') }}
                    @else
                        {{ __('business_directory.member.action_save') }}
                    @endif
                </button>
            </div>
        @endunless
    </form>
</div>
```

- [ ] **Step 4: Verify blade files compile**

Run:
```bash
php artisan view:clear && php artisan view:cache 2>&1 | tail -5
```
Expected: completes without a blade compile error mentioning these three files. (Ignore unrelated warnings.) Then run `php artisan view:clear` again to leave caches clean.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add resources/views/components/business-directory/listing-form-fields.blade.php resources/views/livewire/admin/business-directory/create.blade.php resources/views/livewire/user/business-listing/form.blade.php
git commit -m "feat(business-directory): restyle form, add category + cascading location selects"
```

---

### Task 4: Admin Create — compulsory category + location reset hooks

**Files:**
- Modify: `web/app/Livewire/Admin/BusinessDirectory/Create.php`
- Test: `web/tests/Feature/Admin/BusinessDirectory/CreateTest.php`

- [ ] **Step 1: Write the failing tests**

Add these two methods to the `CreateTest` class in `web/tests/Feature/Admin/BusinessDirectory/CreateTest.php` (before the closing `}` and the private `actingAsAdminWithPermissions`). Also add `use App\Models\BusinessCategory;` to the imports at the top.

```php
    public function test_validation_requires_category(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000020')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['category_id']);
    }

    public function test_successful_submit_persists_category(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        $category = BusinessCategory::factory()->create();

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('category_id', $category->id)
            ->set('business_name', 'Acme Co')
            ->set('phone_primary', '+9779800000021')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(
            $category->id,
            BusinessListing::query()->where('user_id', $owner->id)->value('category_id'),
        );
    }

    public function test_changing_province_clears_dependent_location_fields(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'local_level', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->set('province_id', Province::query()->value('id'))
            ->assertSet('district_id', null)
            ->assertSet('local_level_id', null);
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=CreateTest`
Expected: the three new tests FAIL — `test_validation_requires_category` has no `category_id` error, the others fail on unknown property / unchanged values.

- [ ] **Step 3: Modify `Create.php`**

In `web/app/Livewire/Admin/BusinessDirectory/Create.php`:

a) Add the `category_id` property after `public ?int $userId = null;` (line 32):

```php
    public ?int $category_id = null;
```

b) Add the location reset hooks immediately after the `mount()` method (after line 59):

```php
    public function updatedProvinceId(): void
    {
        $this->district_id = null;
        $this->local_level_id = null;
    }

    public function updatedDistrictId(): void
    {
        $this->local_level_id = null;
    }
```

c) In `rules()`, add the category rule. Insert it into the `$rules` array right after the `'phone_primary'` entry (line 101):

```php
            'category_id' => ['required', 'integer', 'exists:business_categories,id'],
```

d) In `fixedAttributes()`, add `category_id` to the returned array (after `'business_name'`):

```php
            'category_id' => $this->category_id,
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php artisan test --filter=CreateTest`
Expected: PASS (all tests, including the pre-existing ones).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/Admin/BusinessDirectory/Create.php tests/Feature/Admin/BusinessDirectory/CreateTest.php
git commit -m "feat(business-directory): require category + reset location on admin create"
```

---

### Task 5: User self-serve form — compulsory category + location reset hooks

**Files:**
- Modify: `web/app/Livewire/User/BusinessListing/Form.php`
- Test: `web/tests/Feature/User/BusinessListing/FormTest.php`

- [ ] **Step 1: Write the failing tests**

Open `web/tests/Feature/User/BusinessListing/FormTest.php`. Add `use App\Models\BusinessCategory;` to its imports. Add these test methods to the class (mirror the existing tests' setup — they create a Province/District/LocalLevel and `AppSetting` for `business_directory`; if a helper exists, reuse it; otherwise replicate the pattern from existing tests in that file):

```php
    public function test_submit_requires_category(): void
    {
        $user = \App\Models\User::factory()->create(['is_member' => true]);
        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Livewire\User\BusinessListing\Form::class)
            ->set('business_name', 'My Shop')
            ->set('phone_primary', '+9779800000030')
            ->set('province_id', \App\Models\Province::query()->value('id'))
            ->set('district_id', \App\Models\District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['category_id']);
    }

    public function test_submit_persists_category(): void
    {
        $user = \App\Models\User::factory()->create(['is_member' => true]);
        $category = BusinessCategory::factory()->create();
        $this->actingAs($user);

        \Livewire\Livewire::test(\App\Livewire\User\BusinessListing\Form::class)
            ->set('category_id', $category->id)
            ->set('business_name', 'My Shop')
            ->set('phone_primary', '+9779800000031')
            ->set('province_id', \App\Models\Province::query()->value('id'))
            ->set('district_id', \App\Models\District::query()->value('id'))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(
            $category->id,
            \App\Models\BusinessListing::query()->where('user_id', $user->id)->value('category_id'),
        );
    }
```

> Note: confirm the `business_directory` `AppSetting` is configured with `location_required_depth = district` and `gps_enabled = false` in these tests — copy the `AppSetting::updateValue('business_directory', [...])` call from an existing passing test in this file into each new test (or its `setUp`).

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=FormTest`
Expected: the two new tests FAIL.

- [ ] **Step 3: Modify `Form.php`**

In `web/app/Livewire/User/BusinessListing/Form.php`:

a) Add the property after `public string $phone_primary = '';` (line 39):

```php
    public ?int $category_id = null;
```

b) In `mount()`, inside the `if ($this->listing)` block, load the category (after the `phone_primary` assignment, line 70):

```php
            $this->category_id = $this->listing->category_id;
```

c) Add the reset hooks immediately after the `mount()` method (after line 83):

```php
    public function updatedProvinceId(): void
    {
        $this->district_id = null;
        $this->local_level_id = null;
    }

    public function updatedDistrictId(): void
    {
        $this->local_level_id = null;
    }
```

d) In `validateForm()`, add the category rule to the `$rules` array after `'phone_primary'` (line 125):

```php
            'category_id' => ['required', 'integer', 'exists:business_categories,id'],
```

e) In `fixedAttributes()`, add to the returned array after `'business_name'`:

```php
            'category_id' => $this->category_id,
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php artisan test --filter=FormTest`
Expected: PASS (all tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/User/BusinessListing/Form.php tests/Feature/User/BusinessListing/FormTest.php
git commit -m "feat(business-directory): require category + reset location on member form"
```

---

### Task 6: ListingService persists `category_id`

**Why:** `update()` and `resubmit()` already pass `$attributes` straight to `$listing->update()`, and `category_id` is in `$fillable` — so those paths already work once `fixedAttributes()` includes it (Task 4/5). But `submit()` and `createByAdmin()` build the create array key-by-key and must be extended.

**Files:**
- Modify: `web/app/Services/BusinessDirectory/ListingService.php`
- Test: `web/tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`

- [ ] **Step 1: Write the failing test**

Add this method to `web/tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` (reuse the file's existing imports/setup pattern; it already creates Province/District/LocalLevel — confirm and replicate if needed):

```php
    public function test_submit_persists_category_id(): void
    {
        $member = \App\Models\User::factory()->create(['is_member' => true]);
        $category = \App\Models\BusinessCategory::factory()->create();

        $listing = (new \App\Services\BusinessDirectory\ListingService)->submit(
            $member,
            [
                'business_name' => 'Test Biz',
                'phone_primary' => '+9779800000040',
                'province_id' => \App\Models\Province::query()->value('id'),
                'district_id' => \App\Models\District::query()->value('id'),
                'local_level_id' => \App\Models\LocalLevel::query()->value('id'),
                'category_id' => $category->id,
            ],
        );

        $this->assertSame($category->id, $listing->category_id);
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=ListingServiceTest`
Expected: the new test FAILS — `category_id` is null on the created listing.

- [ ] **Step 3: Modify `ListingService.php`**

In `submit()`, add `category_id` to the `BusinessListing::create([...])` array (after the `'phone_primary'` line, ~line 65):

```php
                'category_id' => $attributes['category_id'] ?? null,
```

In `createByAdmin()`, add the same line to its `BusinessListing::create([...])` array (after `'phone_primary'`, ~line 124):

```php
                'category_id' => $attributes['category_id'] ?? null,
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=ListingServiceTest`
Expected: PASS (all tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Services/BusinessDirectory/ListingService.php tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
git commit -m "feat(business-directory): persist category_id in listing service"
```

---

### Task 7: API — category in resource + StoreRequest rule

**Files:**
- Modify: `web/app/Http/Resources/BusinessListingResource.php`
- Modify: `web/app/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequest.php`
- Modify: `web/app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`
- Test: `web/tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`

- [ ] **Step 1: Write the failing tests**

Add to `web/tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php` (reuse its existing imports, tenant-middleware bypass, and auth helper; add `use App\Models\BusinessCategory;`):

```php
    public function test_store_rejects_missing_category(): void
    {
        $user = \App\Models\User::factory()->create(['is_member' => true]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/me/business-listing', [
            'business_name' => 'No Category Biz',
            'phone_primary' => '+9779800000050',
            'province_id' => \App\Models\Province::query()->value('id'),
            'district_id' => \App\Models\District::query()->value('id'),
        ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('category_id', $response->json('errors') ?? $response->json('error.details') ?? []);
    }

    public function test_store_persists_and_returns_category(): void
    {
        $user = \App\Models\User::factory()->create(['is_member' => true]);
        $category = BusinessCategory::factory()->create(['name_en' => 'Retail']);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/me/business-listing', [
            'business_name' => 'Has Category Biz',
            'phone_primary' => '+9779800000051',
            'province_id' => \App\Models\Province::query()->value('id'),
            'district_id' => \App\Models\District::query()->value('id'),
            'category_id' => $category->id,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.listing.category.id', $category->id)
            ->assertJsonPath('data.listing.category.name', 'Retail');
    }
```

> Note: match the 422-error assertion to the project's envelope. Inspect one existing 422 test in this file or `BaseApiRequest` to see whether validation errors land under `errors` or `error.details`, and assert the actual path. Keep only the matching assertion.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=MyBusinessListingApiTest`
Expected: the two new tests FAIL.

- [ ] **Step 3: Add the category block to `BusinessListingResource`**

In `web/app/Http/Resources/BusinessListingResource.php`, inside `toArray()`, add a `category` key right after the `'status'` line (line 37):

```php
            'category' => $this->whenLoaded('category', function () use ($locale) {
                if ($this->category === null) {
                    return null;
                }

                return [
                    'id' => $this->category->id,
                    'name' => $locale === 'ne' && $this->category->name_ne
                        ? $this->category->name_ne
                        : $this->category->name_en,
                    'slug' => $this->category->slug,
                ];
            }),
```

- [ ] **Step 4: Add the category rule + whitelist to `StoreMyBusinessListingRequest`**

In `web/app/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequest.php`:

a) In `rules()`, add to the `$rules` array right after the `'phone_primary'` entry (line 39):

```php
            'category_id' => [...$optional, $isPatch ? 'filled' : 'required', 'integer', 'exists:business_categories,id'],
```

b) In `listingAttributes()`, add `'category_id'` to the `array_flip([...])` whitelist (after `'business_name'`):

```php
            'category_id',
```

- [ ] **Step 5: Load the category relation in the controller responses**

In `web/app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`, add `'category'` to every `->load([...])` call. There are three (in `show()`, `store()`, `update()`), each currently:

```php
$listing->load(['province', 'district', 'localLevel', 'fieldValues.definition']);
```

Change each to:

```php
$listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);
```

- [ ] **Step 6: Run the tests to verify they pass**

Run: `php artisan test --filter=MyBusinessListingApiTest`
Expected: PASS (all tests).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Http/Resources/BusinessListingResource.php app/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequest.php app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php
git commit -m "feat(business-directory): require + serialize category in member API"
```

---

### Task 8: API — categories endpoint + `category_id` filter on index

**Files:**
- Modify: `web/app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`
- Modify: `web/routes/tenant-api.php`
- Modify: `web/database/seeders/ApiEndpointDescriptionsSeeder.php` (via `apis:sync`)
- Test: `web/tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php`

- [ ] **Step 1: Write the failing tests**

Add to `web/tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php` (add `use App\Models\BusinessCategory;` to imports):

```php
    public function test_categories_endpoint_returns_active_categories(): void
    {
        BusinessCategory::factory()->create(['name_en' => 'Retail']);
        BusinessCategory::factory()->create(['name_en' => 'Suppliers']);
        BusinessCategory::factory()->inactive()->create(['name_en' => 'Hidden']);

        $response = $this->getJson('/api/v1/businesses/categories');

        $response->assertOk()
            ->assertJsonPath('meta.count', 2)
            ->assertJsonStructure(['data' => ['items' => [['id', 'name', 'slug']]]]);
    }

    public function test_index_filters_by_category(): void
    {
        $retail = BusinessCategory::factory()->create(['name_en' => 'Retail']);
        $suppliers = BusinessCategory::factory()->create(['name_en' => 'Suppliers']);

        BusinessListing::factory()->create(['business_name' => 'Retail One', 'category_id' => $retail->id]);
        BusinessListing::factory()->create(['business_name' => 'Supplier One', 'category_id' => $suppliers->id]);

        $response = $this->getJson('/api/v1/businesses?category_id='.$retail->id);

        $response->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame('Retail One', $response->json('data.items.0.business_name'));
        $this->assertSame($retail->id, $response->json('data.items.0.category.id'));
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --filter=BusinessDirectoryApiTest`
Expected: the two new tests FAIL (route 404 / no `category` in payload).

- [ ] **Step 3: Add the `categories()` action + `category_id` filter to the controller**

In `web/app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`:

a) Add the import near the top (after the existing `use App\Models\...` lines):

```php
use App\Models\BusinessCategory;
```

b) In `index()`, add the category filter. After the `$localLevelId = ...` line (line 38), add:

```php
        $categoryId = $request->integer('category_id') ?: null;
```

Add `'category'` to the eager-load on line 41:

```php
        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);
```

After the `if ($localLevelId) { ... }` block (line 56), add:

```php
        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }
```

c) In `show()`, add `'category'` to the `$businessListing->load([...])` call (line 85):

```php
        $businessListing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);
```

d) Add a new `categories()` method after `fields()` (after line 106):

```php
    public function categories(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $locale = $request->input('lang', app()->getLocale());

        $categories = BusinessCategory::query()
            ->where('is_active', true)
            ->orderBy('name_en')
            ->get();

        return ApiResponse::success(
            ['items' => $categories->map(fn (BusinessCategory $c) => [
                'id' => $c->id,
                'name' => $locale === 'ne' && $c->name_ne ? $c->name_ne : $c->name_en,
                'slug' => $c->slug,
            ])->all()],
            ['count' => $categories->count()],
        );
    }
```

- [ ] **Step 4: Register the route**

In `web/routes/tenant-api.php`, inside the `Route::middleware('module:business_directory')->prefix('businesses')->group(...)` block, add the `categories` route after the `fields` route and **before** the `{businessListing}` route:

```php
            Route::get('categories', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'categories'])
                ->name('api.v1.businesses.categories');
```

The block should read, in order: `/`, `fields`, `categories`, `{businessListing}`.

- [ ] **Step 5: Run the tests to verify they pass**

Run: `php artisan test --filter=BusinessDirectoryApiTest`
Expected: PASS (all tests).

- [ ] **Step 6: Sync the API tester registry (mandatory per CLAUDE.md)**

Run:
```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```
Then confirm the new endpoint registered:
```bash
git diff --stat database/seeders/ApiEndpointDescriptionsSeeder.php
```
Expected: the seeder file shows a change including `api.v1.businesses.categories`. If `apis:sync` did not add it, hand-add a matching entry to `ApiEndpointDescriptionsSeeder.php` following the format of the existing `api.v1.businesses.fields` entry.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Api/V1/BusinessDirectory/BusinessDirectoryApiTest.php
git commit -m "feat(business-directory): add categories endpoint + category filter"
```

---

### Task 9: Show category in admin detail + index

**Files:**
- Modify: `web/app/Livewire/Admin/BusinessDirectory/Index.php`
- Modify: `web/resources/views/livewire/admin/business-directory/index.blade.php`
- Modify: `web/resources/views/livewire/admin/business-directory/detail.blade.php`

Presentation only — verified by the existing `IndexTest` / `DetailTest` still passing.

- [ ] **Step 1: Eager-load category in the index component**

In `web/app/Livewire/Admin/BusinessDirectory/Index.php`, `render()`, add `'category:id,name_en,name_ne'` to the `->with([...])` array (after the `localLevel` line):

```php
                'category:id,name_en,name_ne',
```

- [ ] **Step 2: Add a category column to the index table**

In `web/resources/views/livewire/admin/business-directory/index.blade.php`:

a) In the `<thead>` row, add a header cell after the business-name `<th>` (line 58):

```blade
                        <th class="px-4 py-3 text-left">{{ __('business_directory.member.field_category') }}</th>
```

b) In the `<tbody>` row, add a matching cell after the business-name `<td>` (after line 86, before the phone `<td>`):

```blade
                            <td class="px-4 py-3 align-top text-text-muted">
                                {{ $listing->category?->name_en ?? '—' }}
                            </td>
```

c) The empty-state row uses `colspan="6"` (line 112). Bump it to `colspan="7"` since a column was added:

```blade
                            <td colspan="7">
```

- [ ] **Step 3: Show category in the detail header card**

In `web/resources/views/livewire/admin/business-directory/detail.blade.php`, inside the header-card `<div>` (the `<div>` that holds the `<h1>` business name, lines 20-29), add a category line after the user `<p>` block (after line 28):

```blade
                <p class="text-sm text-text-muted">
                    {{ __('business_directory.member.field_category') }}:
                    {{ $listing->category?->name_en ?? '—' }}
                </p>
```

> The `Detail` component loads the listing; confirm it eager-loads or lazy-loads `category`. If `$listing->category` triggers a lazy query that the test environment forbids (strict mode), add `'category'` to the `with()`/`load()` in `app/Livewire/Admin/BusinessDirectory/Detail.php`.

- [ ] **Step 4: Run the admin tests**

Run: `php artisan test --filter=IndexTest && php artisan test --filter=DetailTest`
Expected: PASS for both (filter matches `Tests\Feature\Admin\BusinessDirectory\IndexTest` / `DetailTest`).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/Admin/BusinessDirectory/Index.php resources/views/livewire/admin/business-directory/index.blade.php resources/views/livewire/admin/business-directory/detail.blade.php
git commit -m "feat(business-directory): show category in admin index + detail"
```

> If Step 3's note required editing `Detail.php`, add that file to the `git add` list.

---

### Task 10: Demo data seeder

**Why:** Gives the API real listings to return for the app's Phase B. Dev-only, idempotent, runs inside a tenant context.

**Files:**
- Create: `web/database/seeders/BusinessDirectoryDemoSeeder.php`
- Test: `web/tests/Feature/BusinessDirectory/DemoSeederTest.php`

- [ ] **Step 1: Write the failing test**

Create `web/tests/Feature/BusinessDirectory/DemoSeederTest.php`:

```php
<?php

namespace Tests\Feature\BusinessDirectory;

use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use Database\Seeders\BusinessDirectoryDemoSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_active_listings_across_categories(): void
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
        (new SeedDefaultCategories)->run();

        (new BusinessDirectoryDemoSeeder)->run();

        $listings = BusinessListing::query()->where('status', BusinessListing::STATUS_ACTIVE)->get();
        $this->assertGreaterThanOrEqual(9, $listings->count());
        $this->assertSame(3, $listings->pluck('category_id')->unique()->filter()->count());
    }

    public function test_seeder_is_idempotent(): void
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
        (new SeedDefaultCategories)->run();

        (new BusinessDirectoryDemoSeeder)->run();
        $first = BusinessListing::query()->count();
        (new BusinessDirectoryDemoSeeder)->run();

        $this->assertSame($first, BusinessListing::query()->count());
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --filter=DemoSeederTest`
Expected: FAIL — `Class "Database\Seeders\BusinessDirectoryDemoSeeder" not found`.

- [ ] **Step 3: Create the seeder**

Create `web/database/seeders/BusinessDirectoryDemoSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dev/demo data for the Business Directory. Idempotent — keyed on a
 * stable demo email per owner. Run inside a tenant context:
 *
 *   php artisan tenants:run db:seed --argument="class=Database\\Seeders\\BusinessDirectoryDemoSeeder"
 *
 * Never wire this into automatic tenant provisioning.
 */
class BusinessDirectoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $province = Province::query()->where('is_active', true)->first();
        if ($province === null) {
            $this->command?->warn('No provinces — run the administrative-divisions seeder first.');

            return;
        }
        $district = District::query()->where('province_id', $province->id)->first();
        $localLevel = $district
            ? LocalLevel::query()->where('district_id', $district->id)->first()
            : null;

        $categories = BusinessCategory::query()->where('is_active', true)->orderBy('name_en')->get();
        if ($categories->isEmpty()) {
            $this->command?->warn('No categories — run SeedDefaultCategories first.');

            return;
        }

        $names = [
            'Retail' => ['Everest Mart', 'Himalaya Stores', 'Kathmandu Bazaar', 'Annapurna Retail', 'Lumbini General Store', 'Sagarmatha Shop'],
            'Suppliers' => ['Nepal Supply Co', 'Trade Link Suppliers', 'Bagmati Distributors', 'Gandaki Wholesale', 'Koshi Trading', 'Janaki Supplies'],
            'Manufacturer' => ['Yeti Industries', 'Pashupati Manufacturing', 'Buddha Works', 'Machhapuchhre Mills', 'Rara Products', 'Tilicho Factory'],
        ];

        $i = 0;
        foreach ($categories as $category) {
            $list = $names[$category->name_en] ?? ['Demo '.$category->name_en.' Business'];
            foreach ($list as $name) {
                $i++;
                $email = 'demo.business.'.$i.'@example.test';

                $user = User::query()->firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $name.' Owner',
                        'is_member' => true,
                        'password' => bcrypt(Str::random(16)),
                    ],
                );

                if (BusinessListing::query()->where('user_id', $user->id)->exists()) {
                    continue;
                }

                BusinessListing::query()->create([
                    'user_id' => $user->id,
                    'business_name' => $name,
                    'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
                    'phone_primary' => '+9779'.str_pad((string) $i, 9, '0', STR_PAD_LEFT),
                    'province_id' => $province->id,
                    'district_id' => $district?->id,
                    'local_level_id' => $localLevel?->id,
                    'category_id' => $category->id,
                    'status' => BusinessListing::STATUS_ACTIVE,
                    'submitted_at' => now(),
                    'approved_at' => now(),
                ]);
            }
        }

        $this->command?->info("Business directory demo data seeded ({$i} listings).");
    }
}
```

> If the `User` model's `$fillable` does not include `is_member`, set it after creation instead: `$user->forceFill(['is_member' => true])->save();`. Verify against `app/Models/User.php` during implementation.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --filter=DemoSeederTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add database/seeders/BusinessDirectoryDemoSeeder.php tests/Feature/BusinessDirectory/DemoSeederTest.php
git commit -m "feat(business-directory): add idempotent demo data seeder"
```

---

### Task 11: Full regression run

- [ ] **Step 1: Run the whole Business Directory test surface**

Run:
```bash
php artisan test --filter=BusinessDirectory
php artisan test --filter=BusinessListing
php artisan test --filter=ListingService
```
Expected: all PASS. Investigate and fix any failure before proceeding — do not edit tests to make them pass unless the test itself is wrong.

- [ ] **Step 2: Run Pint on changed files**

Run: `vendor/bin/pint app/Services/BusinessDirectory app/Livewire/Admin/BusinessDirectory app/Livewire/User/BusinessListing app/Http/Controllers/Api/V1/BusinessDirectory app/Http/Resources/BusinessListingResource.php app/Http/Requests/Api/V1/BusinessDirectory app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php database/seeders/BusinessDirectoryDemoSeeder.php`
Expected: clean or auto-fixed.

- [ ] **Step 3: Commit any Pint fixes**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-ui-overhaul" ] || { echo "ABORT"; exit 1; }
git add -u app/ database/
git commit -m "style: pint on business directory changes" || echo "nothing to commit"
```

---

## Post-implementation

- Manually verify the admin form at `/admin/business-directory/create` and the member form at `/you/my-business-listing`: category dropdown appears and is required; province → district → local-level cascade and reset correctly; styling matches other admin forms.
- To populate demo data on a tenant: `php artisan tenants:run db:seed --argument="class=Database\\Seeders\\BusinessDirectoryDemoSeeder"` (or run within a `tenancy()` context).
- Hand off to the **ncda app plan** (separate document) for the discovery screen and form fixes.

## Self-Review Notes

- **Spec coverage:** §1.1 restyle → Task 3; §1.2 location dropdowns → Tasks 3+4+5; §1.3 compulsory category → Tasks 3-7; §1.4 seeders → Tasks 2+10; §1.5 API → Tasks 7+8; §1.6 localization → Task 1; §1.7 tests → embedded per task + Task 11. Detail/index display (§1.3 last bullets) → Task 9.
- **Decision 1 honoured:** no migration; `category_id` stays nullable; required only in validation.
- **Type consistency:** `category_id` (int) used uniformly across Livewire properties, service attributes, request rules, and resource. Hooks named `updatedProvinceId` / `updatedDistrictId` to match the snake_case properties `province_id` / `district_id`.
