# Business Directory — Admin "Add Business" Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an "Add business" affordance to the admin business-directory index that opens a dedicated create page; admins can create a listing on behalf of any member who doesn't yet have one. The new listing publishes as `active` (admin authority = implicit approval). Form rules (location depth, GPS, EAV required fields) mirror the member form.

**Architecture:** New Livewire `App\Livewire\Admin\BusinessDirectory\Create` at `/admin/business-directory/create`, gated by `business_directory.moderate`. Reuses `ListingService` via a new `createByAdmin()` method. Form inputs + EAV loop extracted to a shared blade partial used by both the member and admin forms. Single new audit-log action `created_by_admin`.

**Tech Stack:** Laravel 12, Livewire 3, MySQL, PHPUnit. Bilingual (en/ne). No schema changes, no new permissions, no API endpoints.

**Reference spec:** `docs/superpowers/specs/2026-05-15-business-directory-admin-create-design.md`

**Branch:** `feature/business-directory-admin-create` (already created)

---

## File map

| Action | Path |
|---|---|
| Modify | `app/Models/User.php` (+ `businessListing()` HasOne relation) |
| Modify | `app/Models/BusinessDirectoryAuditLog.php` (+ `ACTION_CREATED_BY_ADMIN` constant) |
| Modify | `app/Services/BusinessDirectory/ListingService.php` (+ `createByAdmin()` method) |
| Modify | `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` (+ 2 tests) |
| Create | `resources/views/components/business-directory/listing-form-fields.blade.php` |
| Modify | `resources/views/livewire/user/business-listing/form.blade.php` (use the partial) |
| Modify | `app/Livewire/User/BusinessListing/Form.php` (enforce `is_required` on EAV fields) |
| Modify | `tests/Feature/User/BusinessListing/FormTest.php` (+ required-EAV test) |
| Create | `app/Livewire/Admin/BusinessDirectory/Create.php` |
| Create | `resources/views/livewire/admin/business-directory/create.blade.php` |
| Create | `tests/Feature/Admin/BusinessDirectory/CreateTest.php` |
| Modify | `routes/tenant-web.php` (+ create route, inside `module:business_directory` group) |
| Modify | `resources/views/livewire/admin/business-directory/index.blade.php` (+ "Add business" button) |
| Modify | `lang/en/business_directory.php` (+ create.* keys) |
| Modify | `lang/ne/business_directory.php` (+ create.* keys) |

---

## Task 1: `User::businessListing()` relation

**Why first:** the admin form's owner picker relies on `whereDoesntHave('businessListing')`; everything else depends on it.

**Files:**
- Modify: `app/Models/User.php`
- Test: covered indirectly by Task 7 picker tests; no dedicated unit test (single one-line Eloquent relation).

- [ ] **Step 1: Add the relation just after `member()`**

In `app/Models/User.php`, locate the `member()` method (around line 89) and add a new method directly below it:

```php
public function businessListing(): HasOne
{
    return $this->hasOne(BusinessListing::class);
}
```

The `HasOne` import already exists at the top of the file (line 8). No new use statement needed. No new use statement for `BusinessListing` is required either — Eloquent resolves the FQCN from the string, but for clarity add `use App\Models\BusinessListing;` if the IDE flags it; otherwise just write the FQCN inline: `return $this->hasOne(\App\Models\BusinessListing::class);`. Keep the inline FQCN to avoid a circular-feeling import inside the `App\Models` namespace.

- [ ] **Step 2: Smoke test from tinker (no commit yet)**

```bash
php artisan tinker --execute='dump(\App\Models\User::query()->whereDoesntHave("businessListing")->limit(1)->toRawSql());'
```

Expected: a SQL string containing `not exists (select * from business_listings where business_listings.user_id = users.id)`. If you see an error about an undefined relation, recheck the method body.

- [ ] **Step 3: Commit**

```bash
git add app/Models/User.php
git commit -m "feat(user): add businessListing HasOne relation

Used by the admin business-directory create page's owner picker to
exclude users who already have a listing (DB enforces unique(user_id)).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 2: `BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN` constant

**Files:**
- Modify: `app/Models/BusinessDirectoryAuditLog.php`

- [ ] **Step 1: Add constant**

In `app/Models/BusinessDirectoryAuditLog.php`, add the new constant directly after `ACTION_MEMBER_RESUBMITTED` (around line 34):

```php
public const ACTION_CREATED_BY_ADMIN = 'created_by_admin';
```

- [ ] **Step 2: Commit**

```bash
git add app/Models/BusinessDirectoryAuditLog.php
git commit -m "feat(business-directory): add created_by_admin audit action constant

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 3: `ListingService::createByAdmin()` (TDD)

**Files:**
- Modify: `app/Services/BusinessDirectory/ListingService.php`
- Test: `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`

- [ ] **Step 1: Write the failing test for happy-path create**

Open `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` and look at the existing setUp + helpers; mirror them. Append this test method to the class (keep existing tests intact):

```php
public function test_createByAdmin_publishes_listing_as_active_with_admin_as_approver(): void
{
    $owner = \App\Models\User::factory()->create();
    $admin = \App\Models\AdminUser::factory()->create();

    $service = app(\App\Services\BusinessDirectory\ListingService::class);

    $listing = $service->createByAdmin($owner, $admin, [
        'business_name' => 'Admin Created Co',
        'phone_primary' => '+9779800000001',
        'province_id'   => \App\Models\Province::query()->value('id'),
        'district_id'   => \App\Models\District::query()->value('id'),
        'local_level_id'=> \App\Models\LocalLevel::query()->value('id'),
        'gps_lat'       => null,
        'gps_lng'       => null,
    ]);

    $this->assertSame(\App\Models\BusinessListing::STATUS_ACTIVE, $listing->status);
    $this->assertSame($owner->id, $listing->user_id);
    $this->assertSame($admin->id, $listing->approved_by);
    $this->assertNotNull($listing->approved_at);
    $this->assertNotNull($listing->submitted_at);

    $log = \App\Models\BusinessDirectoryAuditLog::query()
        ->where('listing_id', $listing->id)
        ->where('action', \App\Models\BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN)
        ->first();
    $this->assertNotNull($log, 'expected a created_by_admin audit log row');
    $this->assertSame($admin->id, $log->actor_admin_id);
    $this->assertSame(['owner_user_id' => $owner->id], $log->meta_json);
}
```

- [ ] **Step 2: Run the test, expect failure**

```bash
php artisan test --filter test_createByAdmin_publishes_listing_as_active_with_admin_as_approver
```

Expected: 1 failed (no method `createByAdmin` on `ListingService`).

- [ ] **Step 3: Write the failing test for auto_approve independence**

Append this second test to the same file:

```php
public function test_createByAdmin_forces_active_even_when_auto_approve_is_off(): void
{
    \App\Models\AppSetting::updateValue('business_directory', [
        'value_json' => [
            'auto_approve' => false,
            'gps_enabled' => false,
            'public_enabled' => true,
            'location_required_depth' => 'district',
        ],
    ]);

    $owner = \App\Models\User::factory()->create();
    $admin = \App\Models\AdminUser::factory()->create();

    $listing = app(\App\Services\BusinessDirectory\ListingService::class)
        ->createByAdmin($owner, $admin, [
            'business_name' => 'Auto Off Co',
            'phone_primary' => '+9779800000002',
            'province_id'   => \App\Models\Province::query()->value('id'),
            'district_id'   => \App\Models\District::query()->value('id'),
            'local_level_id'=> \App\Models\LocalLevel::query()->value('id'),
        ]);

    $this->assertSame(\App\Models\BusinessListing::STATUS_ACTIVE, $listing->status);
}
```

- [ ] **Step 4: Run both tests, expect failure**

```bash
php artisan test --filter createByAdmin
```

Expected: 2 failed (both — method still missing).

- [ ] **Step 5: Implement `createByAdmin` on `ListingService`**

Open `app/Services/BusinessDirectory/ListingService.php`. Just below the existing `submit()` method (around line 99, after the closing `}` of `submit`), insert this method. Make sure not to touch `submit()`:

```php
    /**
     * Admin-driven create-on-behalf entry point. Publishes the listing as
     * `active` immediately — admin authority is treated as implicit approval,
     * so the `auto_approve` tenant setting is ignored. The audit log captures
     * the admin actor; no notification is dispatched (the member did not
     * initiate this and "your listing was approved" would be misleading).
     *
     * Caller must have authorized via `business_directory.moderate`.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, FieldInput>  $fieldInputs
     */
    public function createByAdmin(
        User $owner,
        AdminUser $admin,
        array $attributes,
        array $fieldInputs = [],
    ): BusinessListing {
        return DB::transaction(function () use ($owner, $admin, $attributes, $fieldInputs) {
            $listing = BusinessListing::create([
                'user_id' => $owner->id,
                'business_name' => $attributes['business_name'],
                'slug' => SlugGenerator::generate($attributes['business_name']),
                'phone_primary' => $attributes['phone_primary'],
                'province_id' => $attributes['province_id'] ?? null,
                'district_id' => $attributes['district_id'] ?? null,
                'local_level_id' => $attributes['local_level_id'] ?? null,
                'gps_lat' => $attributes['gps_lat'] ?? null,
                'gps_lng' => $attributes['gps_lng'] ?? null,
                'status' => BusinessListing::STATUS_ACTIVE,
                'submitted_at' => now(),
                'approved_at' => now(),
                'approved_by' => $admin->id,
            ]);

            $this->upsertFieldValues($listing, $fieldInputs);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN,
                'meta_json' => ['owner_user_id' => $owner->id],
                'created_at' => now(),
            ]);

            return $listing->fresh(['fieldValues.definition']);
        });
    }
```

- [ ] **Step 6: Run the tests, expect green**

```bash
php artisan test --filter createByAdmin
```

Expected: 2 passed.

- [ ] **Step 7: Commit**

```bash
git add app/Services/BusinessDirectory/ListingService.php app/Models/BusinessDirectoryAuditLog.php tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
git commit -m "feat(business-directory): createByAdmin service + audit action

Adds ListingService::createByAdmin for admin create-on-behalf flow.
Publishes the listing as active regardless of auto_approve, with the
admin recorded as approver. Writes a created_by_admin audit log row;
no notification dispatched.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 4: i18n keys for the create page

**Why before the view tasks:** the blades will reference these keys; landing them first lets us write blade code without keystroke detours.

**Files:**
- Modify: `lang/en/business_directory.php`
- Modify: `lang/ne/business_directory.php`

- [ ] **Step 1: Add English keys**

In `lang/en/business_directory.php`, inside the existing `'admin' => [...]` array, add these keys at the **bottom** of the array (before the closing `],`):

```php
        // ── Admin create-on-behalf ───────────────────────────────
        'add_business_button' => 'Add business',
        'create_title' => 'Add a business listing',
        'create_subtitle' => 'Create a listing on behalf of a member.',
        'create_owner_label' => 'Listing owner',
        'create_owner_placeholder' => 'Select a member…',
        'create_owner_help' => 'Only members without an existing listing are shown.',
        'create_button' => 'Create listing',
        'created_ok' => 'Listing created and published.',
        'create_no_eligible_users' => 'No members are eligible — all current members already have a listing.',
```

- [ ] **Step 2: Add Nepali keys**

In `lang/ne/business_directory.php`, mirror the same structure:

```php
        // ── Admin create-on-behalf ───────────────────────────────
        'add_business_button' => 'व्यवसाय थप्नुहोस्',
        'create_title' => 'व्यवसाय लिस्टिङ थप्नुहोस्',
        'create_subtitle' => 'सदस्यको तर्फबाट लिस्टिङ सिर्जना गर्नुहोस्।',
        'create_owner_label' => 'लिस्टिङको स्वामी',
        'create_owner_placeholder' => 'सदस्य छान्नुहोस्…',
        'create_owner_help' => 'पहिले नै लिस्टिङ नभएका सदस्यहरू मात्र देखाइन्छ।',
        'create_button' => 'लिस्टिङ सिर्जना गर्नुहोस्',
        'created_ok' => 'लिस्टिङ सिर्जना भयो र प्रकाशित गरियो।',
        'create_no_eligible_users' => 'कुनै पनि सदस्य योग्य छैनन् — सबै हालका सदस्यहरूको पहिले नै लिस्टिङ छ।',
```

- [ ] **Step 3: Commit**

```bash
git add lang/en/business_directory.php lang/ne/business_directory.php
git commit -m "i18n(business-directory): translations for admin create page

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 5: Shared blade partial + refactor member form

**Goal:** extract the fixed columns + GPS block + EAV loop into one partial so admin and member forms render the same field set. No behavior change yet — the member form's tests must still pass after this refactor.

**Files:**
- Create: `resources/views/components/business-directory/listing-form-fields.blade.php`
- Modify: `resources/views/livewire/user/business-listing/form.blade.php`

- [ ] **Step 1: Create the partial**

Path: `resources/views/components/business-directory/listing-form-fields.blade.php`

```blade
@props([
    'locationDepth' => 'district',
    'gpsEnabled' => false,
    'definitions' => collect(),
])

{{-- Fixed columns --}}
<div>
    <label class="block text-sm font-medium" for="business_name">
        {{ __('business_directory.member.field_business_name') }}
    </label>
    <input id="business_name" type="text" class="input input-bordered w-full"
        wire:model.defer="business_name" maxlength="160" />
    @error('business_name')
        <p class="text-error text-sm mt-1">{{ $message }}</p>
    @enderror
</div>

<div>
    <label class="block text-sm font-medium" for="phone_primary">
        {{ __('business_directory.member.field_phone_primary') }}
    </label>
    <input id="phone_primary" type="tel" class="input input-bordered w-full"
        wire:model.defer="phone_primary" maxlength="32" />
    @error('phone_primary')
        <p class="text-error text-sm mt-1">{{ $message }}</p>
    @enderror
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div>
        <label class="block text-sm font-medium" for="province_id">
            {{ __('business_directory.member.field_province') }}
        </label>
        <input id="province_id" type="number" class="input input-bordered w-full"
            wire:model.defer="province_id" />
        @error('province_id')
            <p class="text-error text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>

    @if ($locationDepth === 'district' || $locationDepth === 'local_level')
        <div>
            <label class="block text-sm font-medium" for="district_id">
                {{ __('business_directory.member.field_district') }}
            </label>
            <input id="district_id" type="number" class="input input-bordered w-full"
                wire:model.defer="district_id" />
            @error('district_id')
                <p class="text-error text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
    @endif

    @if ($locationDepth === 'local_level')
        <div>
            <label class="block text-sm font-medium" for="local_level_id">
                {{ __('business_directory.member.field_local_level') }}
            </label>
            <input id="local_level_id" type="number" class="input input-bordered w-full"
                wire:model.defer="local_level_id" />
            @error('local_level_id')
                <p class="text-error text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
    @endif
</div>

@if ($gpsEnabled)
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium" for="gps_lat">
                {{ __('business_directory.member.field_gps_lat') }}
            </label>
            <input id="gps_lat" type="text" class="input input-bordered w-full"
                wire:model.defer="gps_lat" />
            @error('gps_lat')
                <p class="text-error text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label class="block text-sm font-medium" for="gps_lng">
                {{ __('business_directory.member.field_gps_lng') }}
            </label>
            <input id="gps_lng" type="text" class="input input-bordered w-full"
                wire:model.defer="gps_lng" />
            @error('gps_lng')
                <p class="text-error text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>
@endif

{{-- Dynamic field definitions --}}
@foreach ($definitions as $def)
    <div>
        <label class="block text-sm font-medium" for="field-{{ $def->id }}">
            {{ app()->getLocale() === 'ne' ? $def->label_ne : $def->label_en }}
            @if ($def->is_required)
                <span class="text-error">*</span>
            @endif
        </label>

        @switch($def->type)
            @case(\App\Models\BusinessListingFieldDefinition::TYPE_TEXTAREA)
                <textarea id="field-{{ $def->id }}" class="textarea textarea-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}"></textarea>
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_NUMBER)
                <input id="field-{{ $def->id }}" type="number" class="input input-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}" />
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_EMAIL)
                <input id="field-{{ $def->id }}" type="email" class="input input-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}" />
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_URL)
                <input id="field-{{ $def->id }}" type="url" class="input input-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}" />
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_PHONE)
                <input id="field-{{ $def->id }}" type="tel" class="input input-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}" />
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_SELECT)
                <select id="field-{{ $def->id }}" class="select select-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}">
                    <option value="">—</option>
                    @foreach ((array) ($def->options_json ?? []) as $opt)
                        <option value="{{ $opt }}">{{ $opt }}</option>
                    @endforeach
                </select>
                @break

            @case(\App\Models\BusinessListingFieldDefinition::TYPE_IMAGE)
                <input id="field-{{ $def->id }}" type="file" accept="image/*"
                    class="file-input file-input-bordered w-full"
                    wire:model="fieldImages.{{ $def->id }}" />
                @break

            @default
                <input id="field-{{ $def->id }}" type="text" class="input input-bordered w-full"
                    wire:model.defer="fieldValues.{{ $def->id }}" />
        @endswitch

        @error('fieldValues.' . $def->id)
            <p class="text-error text-sm mt-1">{{ $message }}</p>
        @enderror
        @error('fieldImages.' . $def->id)
            <p class="text-error text-sm mt-1">{{ $message }}</p>
        @enderror
    </div>
@endforeach
```

- [ ] **Step 2: Refactor the member form blade to use the partial**

Open `resources/views/livewire/user/business-listing/form.blade.php`. Replace the entire `<fieldset>...</fieldset>` block (lines 38–188) with this single line:

```blade
        <fieldset @disabled($readonly) class="space-y-4">
            <x-business-directory.listing-form-fields
                :locationDepth="$locationDepth"
                :gpsEnabled="$gpsEnabled"
                :definitions="$definitions" />
        </fieldset>
```

Leave everything outside the fieldset (state banner, form tag, submit button, flash) untouched.

- [ ] **Step 3: Run the member form tests**

```bash
php artisan test --filter "Tests\\Feature\\User\\BusinessListing\\FormTest"
```

Expected: all member form tests still pass (the refactor is behaviour-preserving — the partial renders identical markup).

If any test fails because of a Tailwind class/attribute mismatch, recheck the partial against the original blade (lines 38–188). Typical drift: missing `class="textarea textarea-bordered w-full"` on textarea, or missing `accept="image/*"` on image input.

- [ ] **Step 4: Commit**

```bash
git add resources/views/components/business-directory/listing-form-fields.blade.php resources/views/livewire/user/business-listing/form.blade.php
git commit -m "refactor(business-directory): extract shared listing form partial

Pulls the fixed-column + GPS block + EAV loop out of the member form
into a Blade component that the upcoming admin create page will reuse.
No behaviour change — existing member form tests pass unchanged.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 6: Enforce `is_required` on EAV fields (parity fix)

**Why now:** the admin form will enforce it; the member form should match. The spec calls this out explicitly. One validator hunk on each form.

**Files:**
- Modify: `app/Livewire/User/BusinessListing/Form.php`
- Modify: `tests/Feature/User/BusinessListing/FormTest.php`

- [ ] **Step 1: Write the failing test**

Open `tests/Feature/User/BusinessListing/FormTest.php`. Look at any existing successful-submit test to mirror its fixture setup. Append:

```php
public function test_member_submit_rejects_when_required_eav_field_is_blank(): void
{
    $this->seedMinimalLocations(); // existing helper or inline the province/district/local_level rows
    $user = \App\Models\User::factory()->create();

    \App\Models\BusinessListingFieldDefinition::create([
        'key' => 'tax_id',
        'label_en' => 'Tax ID',
        'label_ne' => 'कर परिचय',
        'type' => \App\Models\BusinessListingFieldDefinition::TYPE_TEXT,
        'is_required' => true,
        'sort_order' => 1,
    ]);

    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Livewire\User\BusinessListing\Form::class)
        ->set('business_name', 'Acme Co')
        ->set('phone_primary', '+9779800000003')
        ->set('province_id', \App\Models\Province::query()->value('id'))
        ->set('district_id', \App\Models\District::query()->value('id'))
        // intentionally NOT setting fieldValues.* for the required text field
        ->call('submit')
        ->assertHasErrors(['fieldValues.*']);
}
```

If `seedMinimalLocations()` isn't already in the test class, inline it:

```php
private function seedMinimalLocations(): void
{
    $province = \App\Models\Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
    $district = \App\Models\District::create([
        'province_id' => $province->id,
        'name_en' => 'Kathmandu',
        'is_active' => true,
    ]);
    \App\Models\LocalLevel::create([
        'district_id' => $district->id,
        'name_en' => 'KMC',
        'type' => 'metropolitan',
        'is_active' => true,
    ]);
}
```

- [ ] **Step 2: Run the test, expect failure**

```bash
php artisan test --filter test_member_submit_rejects_when_required_eav_field_is_blank
```

Expected: 1 failed (test passes through validation today because `is_required` isn't enforced server-side).

- [ ] **Step 3: Add `is_required` enforcement to `Form::validateForm`**

Open `app/Livewire/User/BusinessListing/Form.php`. Replace the entire `validateForm()` method (lines 119–144) with:

```php
    private function validateForm(): void
    {
        $depth = (string) ($this->settings()['location_required_depth'] ?? 'district');

        $rules = [
            'business_name' => ['required', 'string', 'max:160'],
            'phone_primary' => ['required', 'string', 'max:32'],
        ];

        if (in_array($depth, ['province', 'district', 'local_level'], true)) {
            $rules['province_id'] = ['required', 'integer', 'exists:provinces,id'];
        }
        if (in_array($depth, ['district', 'local_level'], true)) {
            $rules['district_id'] = ['required', 'integer', 'exists:districts,id'];
        }
        if ($depth === 'local_level') {
            $rules['local_level_id'] = ['required', 'integer', 'exists:local_levels,id'];
        }

        if ($this->gpsEnabled()) {
            $rules['gps_lat'] = ['nullable', 'numeric', 'between:-90,90'];
            $rules['gps_lng'] = ['nullable', 'numeric', 'between:-180,180'];
        }

        foreach (BusinessListingFieldDefinition::query()->where('is_required', true)->get() as $def) {
            if ($def->type === BusinessListingFieldDefinition::TYPE_IMAGE) {
                // Image fields keep their existing value on edit; require only when
                // the listing has no stored image yet.
                $alreadyHasImage = $this->listing
                    && $this->listing->fieldValues
                        ->firstWhere('field_definition_id', $def->id)?->value_image_path;
                if (! $alreadyHasImage) {
                    $rules['fieldImages.'.$def->id] = ['required'];
                }
            } else {
                $rules['fieldValues.'.$def->id] = ['required'];
            }
        }

        $this->validate($rules);
    }
```

- [ ] **Step 4: Run the new test, expect green**

```bash
php artisan test --filter test_member_submit_rejects_when_required_eav_field_is_blank
```

Expected: 1 passed.

- [ ] **Step 5: Run the full member form test class to ensure no regression**

```bash
php artisan test --filter "Tests\\Feature\\User\\BusinessListing\\FormTest"
```

Expected: all passing. If a previously-green test now fails because it didn't set a required EAV field, fix the test fixture (set the field value).

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/User/BusinessListing/Form.php tests/Feature/User/BusinessListing/FormTest.php
git commit -m "fix(business-directory): enforce is_required on member EAV fields

Brings the member form's server-side validation in line with the
admin-create page (about to land) and with the label-level required
indicator that the blade has always shown. Image fields keep their
existing stored value on edit and only require when no prior image
exists, so re-saves don't force a re-upload.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 7: Admin `Create` Livewire component + tests

**Files:**
- Create: `app/Livewire/Admin/BusinessDirectory/Create.php`
- Create: `resources/views/livewire/admin/business-directory/create.blade.php`
- Create: `tests/Feature/Admin/BusinessDirectory/CreateTest.php`

The TDD approach for a Livewire component is: stub the component minimally so Livewire can mount it in tests, then add tests one-by-one, then flesh out behaviour.

- [ ] **Step 1: Stub the component (so Livewire can resolve it in tests)**

Create `app/Livewire/Admin/BusinessDirectory/Create.php`:

```php
<?php

namespace App\Livewire\Admin\BusinessDirectory;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Models\User;
use App\Services\BusinessDirectory\ListingService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Admin create-on-behalf page for the business directory module.
 *
 * Owner picker is restricted to users who don't already have a listing
 * (DB enforces unique(user_id)). Form rules mirror the member form
 * exactly: location depth + GPS toggle + is_required EAV fields are all
 * driven by app_settings.business_directory + BusinessListingFieldDefinition.
 *
 * The created listing publishes as `active` regardless of the tenant's
 * `auto_approve` setting — admin authority is treated as implicit approval.
 */
class Create extends Component
{
    use WithFileUploads;

    public ?int $userId = null;

    public string $business_name = '';

    public string $phone_primary = '';

    public ?int $province_id = null;

    public ?int $district_id = null;

    public ?int $local_level_id = null;

    public ?string $gps_lat = null;

    public ?string $gps_lng = null;

    /** @var array<int, mixed> values keyed by field_definition.id */
    public array $fieldValues = [];

    /** @var array<int, mixed> uploads keyed by field_definition.id */
    public array $fieldImages = [];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.moderate')) {
            abort(403);
        }
    }

    public function submit(ListingService $service): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.moderate')) {
            abort(403);
        }

        $this->validate($this->rules());

        /** @var User $owner */
        $owner = User::query()->findOrFail($this->userId);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $listing = $service->createByAdmin($owner, $admin, $this->fixedAttributes(), $this->collectFieldInputs());

        session()->flash('ok', __('business_directory.admin.created_ok'));
        $this->redirectRoute('admin.business-directory.show', ['listing' => $listing->id]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        $depth = (string) ($this->settings()['location_required_depth'] ?? 'district');

        $rules = [
            'userId' => [
                'required',
                'integer',
                'exists:users,id',
                Rule::unique('business_listings', 'user_id'),
            ],
            'business_name' => ['required', 'string', 'max:160'],
            'phone_primary' => ['required', 'string', 'max:32'],
        ];

        if (in_array($depth, ['province', 'district', 'local_level'], true)) {
            $rules['province_id'] = ['required', 'integer', 'exists:provinces,id'];
        }
        if (in_array($depth, ['district', 'local_level'], true)) {
            $rules['district_id'] = ['required', 'integer', 'exists:districts,id'];
        }
        if ($depth === 'local_level') {
            $rules['local_level_id'] = ['required', 'integer', 'exists:local_levels,id'];
        }

        if ($this->gpsEnabled()) {
            $rules['gps_lat'] = ['nullable', 'numeric', 'between:-90,90'];
            $rules['gps_lng'] = ['nullable', 'numeric', 'between:-180,180'];
        }

        foreach (BusinessListingFieldDefinition::query()->where('is_required', true)->get() as $def) {
            if ($def->type === BusinessListingFieldDefinition::TYPE_IMAGE) {
                $rules['fieldImages.'.$def->id] = ['required'];
            } else {
                $rules['fieldValues.'.$def->id] = ['required'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function fixedAttributes(): array
    {
        return [
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function collectFieldInputs(): array
    {
        $inputs = [];

        foreach (BusinessListingFieldDefinition::query()->orderBy('sort_order')->get() as $def) {
            $entry = ['field_definition_id' => $def->id];

            if ($def->type === BusinessListingFieldDefinition::TYPE_NUMBER) {
                $entry['value_number'] = $this->fieldValues[$def->id] ?? null;
            } elseif ($def->type === BusinessListingFieldDefinition::TYPE_IMAGE) {
                if (isset($this->fieldImages[$def->id]) && $this->fieldImages[$def->id]) {
                    $entry['value_image'] = $this->fieldImages[$def->id];
                }
            } else {
                $entry['value_text'] = $this->fieldValues[$def->id] ?? null;
            }

            $inputs[] = $entry;
        }

        return $inputs;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return (array) (AppSetting::query()->where('key', 'business_directory')->first()?->value_json ?? []);
    }

    private function gpsEnabled(): bool
    {
        return (bool) ($this->settings()['gps_enabled'] ?? false);
    }

    public function render(): View
    {
        /** @var Collection<int, User> $eligibleUsers */
        $eligibleUsers = User::query()
            ->where('is_member', true)
            ->whereDoesntHave('businessListing')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $definitions = BusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.business-directory.create', [
            'eligibleUsers' => $eligibleUsers,
            'definitions' => $definitions,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Create the blade view**

Create `resources/views/livewire/admin/business-directory/create.blade.php`:

```blade
@section('title', __('business_directory.admin.create_title'))

<div class="space-y-6 p-4 max-w-3xl">
    <div>
        <h1 class="text-xl font-semibold text-text">{{ __('business_directory.admin.create_title') }}</h1>
        <p class="text-sm text-text-muted">{{ __('business_directory.admin.create_subtitle') }}</p>
    </div>

    <form wire:submit.prevent="submit" class="space-y-4">
        {{-- Owner picker --}}
        <div>
            <label class="block text-sm font-medium" for="userId">
                {{ __('business_directory.admin.create_owner_label') }}
            </label>
            <select id="userId" wire:model.live="userId"
                    class="select select-bordered w-full"
                    data-testid="owner-picker">
                <option value="">{{ __('business_directory.admin.create_owner_placeholder') }}</option>
                @forelse ($eligibleUsers as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}</option>
                @empty
                @endforelse
            </select>
            <p class="text-xs text-text-muted mt-1">{{ __('business_directory.admin.create_owner_help') }}</p>
            @if ($eligibleUsers->isEmpty())
                <p class="text-sm text-text-muted mt-2">{{ __('business_directory.admin.create_no_eligible_users') }}</p>
            @endif
            @error('userId')
                <p class="text-error text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        <x-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions" />

        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" data-testid="submit-create">
                {{ __('business_directory.admin.create_button') }}
            </button>
        </div>
    </form>
</div>
```

- [ ] **Step 3: Create the feature test file with the permission test first**

Create `tests/Feature/Admin/BusinessDirectory/CreateTest.php`:

```php
<?php

namespace Tests\Feature\Admin\BusinessDirectory;

use App\Livewire\Admin\BusinessDirectory\Create;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\BusinessDirectoryAuditLog;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Permission;
use App\Models\Province;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CreateTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'KMC',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_moderate_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new Create();

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_owner_picker_excludes_users_with_existing_listing(): void
    {
        $withListing = User::factory()->create(['is_member' => true]);
        $withoutListing = User::factory()->create(['is_member' => true]);
        BusinessListing::factory()->create(['user_id' => $withListing->id]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->assertViewHas('eligibleUsers', function ($users) use ($withListing, $withoutListing) {
                $ids = $users->pluck('id')->all();
                return ! in_array($withListing->id, $ids, true)
                    && in_array($withoutListing->id, $ids, true);
            });
    }

    public function test_validation_requires_district_when_depth_is_district(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000010')
            ->set('province_id', Province::query()->value('id'))
            // district_id intentionally null
            ->call('submit')
            ->assertHasErrors(['district_id']);
    }

    public function test_validation_requires_local_level_when_depth_is_local_level(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'local_level', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000011')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            // local_level_id intentionally null
            ->call('submit')
            ->assertHasErrors(['local_level_id']);
    }

    public function test_gps_bounds_enforced_when_gps_enabled(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => true, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000012')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('gps_lat', '500')   // out of bounds
            ->set('gps_lng', '85.3')
            ->call('submit')
            ->assertHasErrors(['gps_lat']);
    }

    public function test_required_eav_field_rejected_when_blank(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        $def = BusinessListingFieldDefinition::create([
            'key' => 'tax_id',
            'label_en' => 'Tax ID',
            'label_ne' => 'कर परिचय',
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme')
            ->set('phone_primary', '+9779800000013')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            // fieldValues.{$def->id} intentionally absent
            ->call('submit')
            ->assertHasErrors(['fieldValues.'.$def->id]);
    }

    public function test_successful_submit_creates_active_listing_with_admin_as_approver(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);

        $admin = $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Acme Co')
            ->set('phone_primary', '+9779800000014')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasNoErrors();

        $listing = BusinessListing::query()->where('user_id', $owner->id)->first();
        $this->assertNotNull($listing);
        $this->assertSame(BusinessListing::STATUS_ACTIVE, $listing->status);
        $this->assertSame($admin->id, $listing->approved_by);

        $log = BusinessDirectoryAuditLog::query()
            ->where('listing_id', $listing->id)
            ->where('action', BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN)
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->actor_admin_id);
        $this->assertSame(['owner_user_id' => $owner->id], $log->meta_json);
    }

    public function test_cannot_create_second_listing_for_same_user(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['location_required_depth' => 'district', 'gps_enabled' => false, 'auto_approve' => false, 'public_enabled' => true],
        ]);
        $owner = User::factory()->create(['is_member' => true]);
        BusinessListing::factory()->create(['user_id' => $owner->id]);

        $this->actingAsAdminWithPermissions(['business_directory.moderate']);

        Livewire::test(Create::class)
            ->set('userId', $owner->id)
            ->set('business_name', 'Second Co')
            ->set('phone_primary', '+9779800000015')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['userId']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 4: Run all create tests, expect green**

```bash
php artisan test --filter "Tests\\Feature\\Admin\\BusinessDirectory\\CreateTest"
```

Expected: all 8 tests pass. If a test about EAV-required throws "no such column", verify that Task 6 migration / model changes are already merged (they are — Task 6 only touches a Livewire validator, no schema).

If `test_moderate_permission_required_to_mount` fails with a Livewire harness swallowing the abort, fall back to the same pattern as `DetailTest::test_view_permission_required_to_open_detail` — instantiate the component directly and call `mount()`.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Admin/BusinessDirectory/Create.php resources/views/livewire/admin/business-directory/create.blade.php tests/Feature/Admin/BusinessDirectory/CreateTest.php
git commit -m "feat(business-directory): admin create-on-behalf Livewire page

Adds /admin/business-directory/create (registered next task) with an
owner picker restricted to members without an existing listing. The
form honours app_settings.business_directory (depth, gps) and
is_required EAV fields. On submit, ListingService::createByAdmin
publishes the listing as active under the admin's authority and
writes a created_by_admin audit-log row.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 8: Route + index header button

**Files:**
- Modify: `routes/tenant-web.php`
- Modify: `resources/views/livewire/admin/business-directory/index.blade.php`

- [ ] **Step 1: Register the route**

Open `routes/tenant-web.php` and locate the `Business Directory module` block (around line 734). Inside the `Route::middleware('module:business_directory')->group(...)` closure, insert the new route **above** the `…/{listing}` route so the literal `create` segment isn't shadowed (`whereNumber('listing')` already protects against this, but keeping `create` first reflects intent):

```php
        Route::get('/admin/business-directory/create', \App\Livewire\Admin\BusinessDirectory\Create::class)
            ->middleware('admin.permission:business_directory.moderate')
            ->name('admin.business-directory.create');
```

The final block reads, in order:
1. `/admin/business-directory` (Index)
2. `/admin/business-directory/fields` (redirect)
3. `/admin/business-directory/settings` (redirect)
4. `/admin/business-directory/create` ← **new**
5. `/admin/business-directory/{listing}` (Detail)

- [ ] **Step 2: Add the button to the index header**

Open `resources/views/livewire/admin/business-directory/index.blade.php`. Replace the header block at lines 10–22 (the `<div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">…</div>`) with this version that adds an "Add business" action on the right side:

```blade
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('business_directory.module_name') }}
                </span>
                @if ($pendingCount > 0)
                    <span class="inline-flex items-center gap-1 bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
                          data-testid="pending-count-badge">
                        <i class="ph ph-clock"></i>
                        {{ __('business_directory.admin.pending_count_badge', ['count' => $pendingCount]) }}
                    </span>
                @endif
            </div>

            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.moderate'))
                <a href="{{ route('admin.business-directory.create') }}"
                   class="inline-flex items-center gap-1 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90"
                   data-testid="add-business-button">
                    <i class="ph ph-plus"></i>
                    {{ __('business_directory.admin.add_business_button') }}
                </a>
            @endif
        </div>
```

- [ ] **Step 3: Smoke test the route**

```bash
php artisan route:list --columns=Method,URI,Name,Action | grep business-directory
```

Expected output includes a line containing `GET|HEAD admin/business-directory/create … admin.business-directory.create`.

- [ ] **Step 4: Add an index-page assertion that the button renders only with the permission**

Append this test to `tests/Feature/Admin/BusinessDirectory/IndexTest.php` (after the existing tests, before the private helper):

```php
public function test_add_business_button_is_visible_only_with_moderate_permission(): void
{
    $this->actingAsAdminWithPermissions(['business_directory.view']);

    Livewire::test(Index::class)
        ->assertDontSee(__('business_directory.admin.add_business_button'));

    // Now grant moderate and re-render.
    $admin = auth('admin')->user();
    $perm = \App\Models\Permission::query()->firstOrCreate(
        ['name' => 'business_directory.moderate'],
        ['display_name' => 'Moderate business listings', 'group' => 'business_directory'],
    );
    $admin->permissions()->syncWithoutDetaching([$perm->id]);

    Livewire::test(Index::class)
        ->assertSee(__('business_directory.admin.add_business_button'));
}
```

- [ ] **Step 5: Run the index tests, expect green**

```bash
php artisan test --filter "Tests\\Feature\\Admin\\BusinessDirectory\\IndexTest"
```

Expected: all green, including the new button-visibility test.

- [ ] **Step 6: Commit**

```bash
git add routes/tenant-web.php resources/views/livewire/admin/business-directory/index.blade.php tests/Feature/Admin/BusinessDirectory/IndexTest.php
git commit -m "feat(business-directory): wire admin create route + index entry button

Registers GET /admin/business-directory/create under the
business_directory module gate and surfaces an \"Add business\" button
on the admin index header (visible only with business_directory.moderate).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task 9: Final verification

- [ ] **Step 1: Run the full test suite**

```bash
php artisan test
```

Expected: 0 failures. If unrelated tests fail, capture which ones and whether they were red before this branch by switching to `main`, running the same suite, and comparing.

- [ ] **Step 2: Lint**

```bash
vendor/bin/pint --test
```

Expected: no formatting drift. If it lists files, run `vendor/bin/pint` and commit the formatting fixes as a follow-up commit:

```bash
git add -u
git commit -m "style: pint format pass

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

- [ ] **Step 3: Manual smoke (optional)**

```bash
composer dev
```

Then in a browser:
1. Sign in as admin with `business_directory.moderate`.
2. Visit `/admin/business-directory` — verify the "Add business" button appears.
3. Click it — confirm the form renders with owner picker + the configured location depth + GPS toggle.
4. Pick a member without a listing, fill required fields, submit.
5. Confirm redirect to `/admin/business-directory/{id}` showing `Active` status.

- [ ] **Step 4: Push and open PR (only if requested by the user)**

Do not push unprompted. When asked, run `code_5` or:

```bash
git push -u origin feature/business-directory-admin-create
gh pr create --title 'feat(business-directory): admin "Add business" create-on-behalf' --body "$(cat <<'EOF'
## Summary
- Adds /admin/business-directory/create gated by business_directory.moderate
- Owner picker restricted to members without an existing listing
- Listing publishes as active (admin authority = implicit approval); writes a created_by_admin audit log
- Validation parity with member form: location depth, GPS, is_required EAV fields (member form gets the same is_required enforcement)
- Reuses ListingService via a new createByAdmin() method
- Shared blade partial extracted so member + admin forms render the same field set

## Test plan
- [ ] /admin/business-directory shows "Add business" only when admin has business_directory.moderate
- [ ] Owner picker hides users that already have a listing
- [ ] Validation enforces depth (province/district/local_level) per app_settings.business_directory.location_required_depth
- [ ] gps_enabled toggle controls GPS field visibility + bounds validation
- [ ] is_required EAV fields rejected when blank (admin AND member forms)
- [ ] Successful submit → listing is Active, approved_by = admin.id, audit log action=created_by_admin
- [ ] Duplicate-owner attempt fails with userId validation error

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

---

## Self-review

**Spec coverage check (against `2026-05-15-business-directory-admin-create-design.md`):**

| Spec section | Task |
|---|---|
| Decision 1 — only users without existing listing | T1 + T7 picker + T7 unique validator test |
| Decision 2 — admin-created always active | T3 service method + T7 success test |
| Decision 3 — form parity with member form | T6 + T7 validator (depth/gps/required EAV) |
| Decision 4 — dedicated route, not modal | T7 + T8 route |
| Decision 5 — reuse business_directory.moderate permission | T7 mount + submit guards, T8 route middleware |
| Decision 6 — shared blade partial | T5 |
| Decision 7 — no member notification on admin-create | T3 service method (no NotificationDispatcher call) |
| Routing | T8 |
| Livewire Create component | T7 |
| ListingService createByAdmin | T3 |
| Audit log constant | T2 |
| User → businessListing relation | T1 |
| View structure (partial + admin blade) | T5 + T7 |
| i18n keys | T4 |
| Authorization | T7 + T8 (route + mount + submit) |
| Testing | T3 unit + T6 parity + T7 feature + T8 button-visibility |
| Migration / rollback | none needed (pure additive) |

No gaps.

**Placeholder scan:** none — all code, paths, and expected outputs are concrete.

**Type / name consistency check:**
- `ACTION_CREATED_BY_ADMIN` referenced in T3 and T7 — matches T2 definition.
- `createByAdmin(User, AdminUser, array, array)` — same signature in T3 (definition), T7 (call site), and T3 tests.
- `businessListing` relation name — used by T7 picker; defined in T1.
- `'business_directory.moderate'` permission string — same string in T7 mount, T7 submit, T8 route middleware, T8 button visibility, and CreateTest helper.
- View props (`locationDepth`, `gpsEnabled`, `definitions`) — same names in T5 partial, T5 member form refactor, T7 admin blade.

All consistent.
