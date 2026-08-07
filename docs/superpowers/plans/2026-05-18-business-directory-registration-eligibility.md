# Business Directory Registration Eligibility — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a tenant-admin setting that controls who may *create* a business listing — members only, any registered user, or both — defaulting to current open behavior.

**Architecture:** A single resolver (`RegistrationEligibilityResolver`, mirroring the existing `AutoApproveResolver`) reads one new key inside the per-tenant `app_settings.business_directory.value_json` blob. The admin Settings page, the member API, the web user form, and the admin create-on-behalf picker all consult that resolver — the `is_member` check is never duplicated. The gate applies to listing **creation only**; editing an existing listing is never blocked.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, PHPUnit (MySQL test DB). Bilingual en/ne lang files.

**Scope:** This plan covers **Phase A — web only** (the `web` Laravel repo). Phase B — the NCDA Flutter app — is deliberately a *separate* plan, written after Phase A merges and the API is live, because the NCDA repo's `AGENTS.md` mandates probing the real API before planning. See "Phase B handoff" at the end.

**Worktree:** All work happens in the existing worktree `web/.worktrees/biz-eligibility` on branch `feature/biz-directory-eligibility` (already created, off `main`). The design spec is already committed there at `docs/superpowers/specs/2026-05-18-business-directory-registration-eligibility-design.md`. **No database migration is needed** — the setting is a JSON key in an existing row.

**Commit safety:** Every commit step verifies the branch first, in the same shell invocation, per the repo's global git rule. Stage explicit paths only — never `git add -A` or `.` — because sibling worktrees share the repo.

---

## File Structure

| File | Responsibility | Action |
|---|---|---|
| `app/Support/BusinessDirectory/RegistrationEligibilityResolver.php` | Single source of truth: policy + per-user can-register check | Create |
| `tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php` | Resolver behavior under each policy | Create |
| `app/Livewire/Admin/BusinessDirectory/Settings.php` | Tenant admin settings — add the new field | Modify |
| `resources/views/livewire/admin/business-directory/settings.blade.php` | Settings UI — add the select control | Modify |
| `lang/en/business_directory.php`, `lang/ne/business_directory.php` | Bilingual strings | Modify |
| `tests/Feature/Admin/BusinessDirectory/SettingsTest.php` | Settings load/save/validation for the new field | Modify |
| `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php` | API: gate `store()`, add `eligibility` to `show()` | Modify |
| `tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php` | API gate + eligibility block tests | Modify |
| `app/Livewire/User/BusinessListing/Form.php` | Web user form — block new-listing creation when ineligible | Modify |
| `resources/views/livewire/user/business-listing/blocked.blade.php` | The "become a member" blocked state | Create |
| `tests/Feature/User/BusinessListing/FormTest.php` | Web form gate test | Create or Modify (see Task 5) |
| `app/Livewire/Admin/BusinessDirectory/Create.php` | Admin create — owner-picker respects the policy | Modify |
| `tests/Feature/Admin/BusinessDirectory/CreateTest.php` | Owner-picker filtering test | Modify |
| `database/seeders/ApiEndpointDescriptionsSeeder.php` | API tester descriptions for changed endpoints | Modify |

---

## Task 1: RegistrationEligibilityResolver

**Files:**
- Create: `app/Support/BusinessDirectory/RegistrationEligibilityResolver.php`
- Test: `tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php`:

```php
<?php

namespace Tests\Feature\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\User;
use App\Support\BusinessDirectory\RegistrationEligibilityResolver;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationEligibilityResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_defaults_to_both_when_no_setting_row_exists(): void
    {
        $this->assertSame('both', RegistrationEligibilityResolver::policy());
    }

    public function test_policy_falls_back_to_both_for_an_unknown_stored_value(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'garbage'],
        ]);

        $this->assertSame('both', RegistrationEligibilityResolver::policy());
    }

    public function test_members_only_policy_allows_members_and_blocks_non_members(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->assertTrue(RegistrationEligibilityResolver::membersOnly());
        $this->assertTrue(RegistrationEligibilityResolver::userCanRegister($member));
        $this->assertFalse(RegistrationEligibilityResolver::userCanRegister($nonMember));
        $this->assertSame('members_only', RegistrationEligibilityResolver::reasonCode($nonMember));
        $this->assertNull(RegistrationEligibilityResolver::reasonCode($member));
    }

    public function test_registered_and_both_policies_allow_any_authenticated_user(): void
    {
        $nonMember = User::factory()->create(['is_member' => false]);

        foreach (['registered', 'both'] as $policy) {
            AppSetting::query()->updateOrCreate(
                ['key' => 'business_directory'],
                ['value_json' => ['registration_eligibility' => $policy]],
            );

            $this->assertFalse(RegistrationEligibilityResolver::membersOnly());
            $this->assertTrue(RegistrationEligibilityResolver::userCanRegister($nonMember));
        }
    }

    public function test_guest_can_never_register(): void
    {
        $this->assertFalse(RegistrationEligibilityResolver::userCanRegister(null));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php`
Expected: FAIL — `Class "App\Support\BusinessDirectory\RegistrationEligibilityResolver" not found`.

- [ ] **Step 3: Write the resolver**

Create `app/Support/BusinessDirectory/RegistrationEligibilityResolver.php`:

```php
<?php

namespace App\Support\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\User;

/**
 * Resolves the tenant's `business_directory.registration_eligibility`
 * setting — who may CREATE a business listing.
 *
 * Stored in `app_settings` keyed `business_directory` as
 * `value_json: {"registration_eligibility": "members"|"registered"|"both"}`.
 *
 * Three labels, two behaviours: `members` requires the `is_member` flag;
 * `registered` and `both` allow any authenticated user. The gate applies
 * to listing CREATION only — editing an existing listing is never blocked
 * by this resolver.
 */
final class RegistrationEligibilityResolver
{
    public const POLICY_MEMBERS = 'members';

    public const POLICY_REGISTERED = 'registered';

    public const POLICY_BOTH = 'both';

    public const DEFAULT_POLICY = self::POLICY_BOTH;

    /**
     * The stored policy value, defaulting to `both` (open) when unset or
     * when an unrecognised value is found.
     */
    public static function policy(): string
    {
        $row = AppSetting::query()->where('key', 'business_directory')->first();
        $value = (string) ($row?->value_json['registration_eligibility'] ?? self::DEFAULT_POLICY);

        return in_array($value, [self::POLICY_MEMBERS, self::POLICY_REGISTERED, self::POLICY_BOTH], true)
            ? $value
            : self::DEFAULT_POLICY;
    }

    /**
     * True when only members may create a listing.
     */
    public static function membersOnly(): bool
    {
        return self::policy() === self::POLICY_MEMBERS;
    }

    /**
     * Whether the given user may create a NEW business listing. Guests can
     * never register; under the members-only policy the user must carry the
     * `is_member` flag.
     */
    public static function userCanRegister(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (self::membersOnly()) {
            return (bool) $user->is_member;
        }

        return true;
    }

    /**
     * Machine-readable reason a user is blocked, or null when allowed.
     */
    public static function reasonCode(?User $user): ?string
    {
        return self::userCanRegister($user) ? null : 'members_only';
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php`
Expected: PASS — 5 tests.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Support/BusinessDirectory/RegistrationEligibilityResolver.php tests/Feature/BusinessDirectory/RegistrationEligibilityResolverTest.php
git commit -m "feat(business-directory): add registration eligibility resolver"
```

---

## Task 2: Admin Settings — registration eligibility field

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Settings.php`
- Modify: `resources/views/livewire/admin/business-directory/settings.blade.php`
- Modify: `lang/en/business_directory.php`, `lang/ne/business_directory.php`
- Test: `tests/Feature/Admin/BusinessDirectory/SettingsTest.php`

- [ ] **Step 1: Write the failing tests**

Add these four methods to `tests/Feature/Admin/BusinessDirectory/SettingsTest.php`, inside the class (after `test_save_rejects_invalid_location_depth`):

```php
    public function test_mount_defaults_registration_eligibility_to_both(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('registrationEligibility', 'both');
    }

    public function test_mount_loads_persisted_registration_eligibility(): void
    {
        AppSetting::updateValue('business_directory', [
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $this->actingAsAdminWithPermissions(['business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->assertSet('registrationEligibility', 'members');
    }

    public function test_save_persists_registration_eligibility(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('registrationEligibility', 'members')
            ->call('save')
            ->assertHasNoErrors();

        $row = AppSetting::query()->where('key', 'business_directory')->firstOrFail();
        $this->assertSame('members', ((array) $row->value_json)['registration_eligibility']);
    }

    public function test_save_rejects_invalid_registration_eligibility(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.settings.manage']);

        Livewire::test(Settings::class)
            ->set('registrationEligibility', 'staff') // not in allowed set
            ->call('save')
            ->assertHasErrors(['registrationEligibility' => 'in']);

        $this->assertDatabaseMissing('app_settings', ['key' => 'business_directory']);
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/Admin/BusinessDirectory/SettingsTest.php`
Expected: the four new tests FAIL — `registrationEligibility` property does not exist on the component.

- [ ] **Step 3: Add the property to `Settings.php`**

In `app/Livewire/Admin/BusinessDirectory/Settings.php`, add a property after `public string $locationDepth = 'district';`:

```php
    public string $locationDepth = 'district';

    public string $registrationEligibility = 'both';
```

- [ ] **Step 4: Load it in `mount()`**

In `mount()`, add after the `$this->locationDepth = ...` line:

```php
        $this->locationDepth = (string) ($settings['location_required_depth'] ?? 'district');
        $this->registrationEligibility = (string) ($settings['registration_eligibility'] ?? 'both');
```

- [ ] **Step 5: Validate and persist in `save()`**

In `save()`, change the `validate()` call to include the new rule:

```php
        $this->validate([
            'locationDepth' => ['required', 'in:province,district,local_level'],
            'registrationEligibility' => ['required', 'in:members,registered,both'],
        ]);
```

And add the key to the `value_json` array in the `AppSetting::updateValue` call:

```php
        AppSetting::updateValue('business_directory', [
            'value_json' => [
                'gps_enabled'             => $this->gpsEnabled,
                'auto_approve'            => $this->autoApprove,
                'public_enabled'          => $this->publicEnabled,
                'location_required_depth' => $this->locationDepth,
                'registration_eligibility' => $this->registrationEligibility,
            ],
        ], $admin?->id);
```

- [ ] **Step 6: Add the lang strings**

In `lang/en/business_directory.php`, inside the `'admin' => [` array, after the `'location_depth_local_level' => ...` line, add:

```php
        'location_depth_local_level' => 'Up to local level (most specific)',

        'eligibility_label' => 'Who can register a business',
        'eligibility_help' => 'Controls who may create a new business listing. Editing an existing listing is always allowed.',
        'eligibility_members' => 'Members only',
        'eligibility_registered' => 'Any registered user',
        'eligibility_both' => 'Both members and registered users',
```

In `lang/ne/business_directory.php`, inside the `'admin' => [` array, after the `'location_depth_local_level' => ...` line, add:

```php
        'location_depth_local_level' => 'स्थानीय तहसम्म (सबैभन्दा विस्तृत)',

        'eligibility_label' => 'व्यवसाय कसले दर्ता गर्न सक्छ',
        'eligibility_help' => 'नयाँ व्यवसाय सूची कसले सिर्जना गर्न सक्छ भन्ने नियन्त्रण गर्छ। अवस्थित सूची सम्पादन सधैँ अनुमत छ।',
        'eligibility_members' => 'सदस्य मात्र',
        'eligibility_registered' => 'जुनसुकै दर्ता प्रयोगकर्ता',
        'eligibility_both' => 'सदस्य र दर्ता प्रयोगकर्ता दुवै',
```

- [ ] **Step 7: Add the select control to the blade**

In `resources/views/livewire/admin/business-directory/settings.blade.php`, insert this block immediately after the closing `</div>` of the `{{-- Location depth --}}` card and before the `<div class="flex justify-end">` submit block:

```blade
        {{-- Registration eligibility --}}
        <div class="border border-border bg-surface p-5 space-y-3">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('business_directory.admin.eligibility_label') }}
            </h3>
            <p class="text-xs text-text-muted">{{ __('business_directory.admin.eligibility_help') }}</p>

            <select wire:model="registrationEligibility"
                    data-testid="registration-eligibility-select"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="members">{{ __('business_directory.admin.eligibility_members') }}</option>
                <option value="registered">{{ __('business_directory.admin.eligibility_registered') }}</option>
                <option value="both">{{ __('business_directory.admin.eligibility_both') }}</option>
            </select>
            @error('registrationEligibility')
                <span class="text-xs text-rose-600">{{ $message }}</span>
            @enderror
        </div>
```

- [ ] **Step 8: Run the full SettingsTest**

Run: `php artisan test tests/Feature/Admin/BusinessDirectory/SettingsTest.php`
Expected: PASS — all tests, including the four new ones. The pre-existing `test_save_persists_all_four_toggles_to_value_json` still passes because it asserts individual keys, not an exact-array match.

- [ ] **Step 9: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Livewire/Admin/BusinessDirectory/Settings.php resources/views/livewire/admin/business-directory/settings.blade.php lang/en/business_directory.php lang/ne/business_directory.php tests/Feature/Admin/BusinessDirectory/SettingsTest.php
git commit -m "feat(business-directory): add registration eligibility admin setting"
```

---

## Task 3: API — gate the `store` endpoint

**Files:**
- Modify: `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`
- Modify: `lang/en/business_directory.php`, `lang/ne/business_directory.php`
- Test: `tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`

The gate lives in the controller (not `StoreMyBusinessListingRequest::authorize()`) so it can return the standard API error envelope with a specific code, matching how `store()` already returns `409 ALREADY_EXISTS`.

- [ ] **Step 1: Write the failing tests**

Add these three methods to `tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`, inside the class. They reuse the location rows and the `business_directory` setting created in `setUp()`; the helper builds a valid create payload.

```php
    public function test_store_is_blocked_for_non_member_under_members_only_policy(): void
    {
        AppSetting::query()->where('key', 'business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);

        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->postJson('/api/v1/me/business-listing', $this->validCreatePayload());

        $response->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'REGISTRATION_NOT_ELIGIBLE');

        $this->assertDatabaseCount('business_listings', 0);
    }

    public function test_store_is_allowed_for_member_under_members_only_policy(): void
    {
        AppSetting::query()->where('key', 'business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);

        $member = User::factory()->create(['is_member' => true]);

        $response = $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/me/business-listing', $this->validCreatePayload());

        $response->assertStatus(201);
        $this->assertDatabaseCount('business_listings', 1);
    }

    public function test_store_is_allowed_for_non_member_under_default_open_policy(): void
    {
        // setUp() creates the setting row WITHOUT registration_eligibility,
        // so the resolver defaults to `both` (open).
        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->postJson('/api/v1/me/business-listing', $this->validCreatePayload());

        $response->assertStatus(201);
    }
```

Then add this helper method to the same class (it builds a payload valid against the `local_level` depth set in `setUp()`):

```php
    /**
     * @return array<string, mixed>
     */
    private function validCreatePayload(): array
    {
        $category = BusinessCategory::create([
            'name_en' => 'Retail '.uniqid(),
            'slug' => 'retail-'.uniqid(),
            'is_active' => true,
        ]);

        return [
            'business_name' => 'Test Business',
            'phone_primary' => '9800000000',
            'category_id' => $category->id,
            'province_id' => Province::query()->value('id'),
            'district_id' => District::query()->value('id'),
            'local_level_id' => LocalLevel::query()->value('id'),
        ];
    }
```

> Note: if `MyBusinessListingApiTest` already defines a payload helper or creates a `BusinessCategory`, reuse the existing one instead of adding a duplicate — read the file's existing `test_store_creates_listing_as_pending` test first and follow its exact payload-building approach. The names above (`validCreatePayload`, the `BusinessCategory` fields) must match whatever that test already does.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`
Expected: `test_store_is_blocked_for_non_member_under_members_only_policy` FAILS — currently returns `201` instead of `403`.

- [ ] **Step 3: Add the gate to the controller**

In `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`, add the import near the other `use` statements:

```php
use App\Support\BusinessDirectory\RegistrationEligibilityResolver;
```

Then change the start of `store()` so the eligibility check runs before the `currentListing()` check:

```php
    public function store(StoreMyBusinessListingRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! RegistrationEligibilityResolver::userCanRegister($user)) {
            return ApiResponse::error(
                'REGISTRATION_NOT_ELIGIBLE',
                __('business_directory.api.registration_not_eligible'),
                status: 403,
            );
        }

        if ($this->currentListing() !== null) {
            return ApiResponse::error(
                'ALREADY_EXISTS',
                __('You already have a business listing. Use PATCH to update it.'),
                status: 409,
            );
        }
```

(The rest of `store()` is unchanged.)

- [ ] **Step 4: Add the lang string**

`lang/en/business_directory.php` and `lang/ne/business_directory.php` have top-level keys `module_name`, `fields`, `admin`, `member`, `flash`, `unlist_notification` — there is no `api` block yet. Add one. In `lang/en/business_directory.php`, add a new top-level array (place it after the `'admin' => [ ... ],` block's closing `],`):

```php
    'api' => [
        'registration_not_eligible' => 'Only members can register a business. Apply for membership to get listed.',
    ],
```

In `lang/ne/business_directory.php`, in the same position:

```php
    'api' => [
        'registration_not_eligible' => 'सदस्यले मात्र व्यवसाय दर्ता गर्न सक्छन्। सूचीकृत हुन सदस्यता आवेदन दिनुहोस्।',
    ],
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`
Expected: PASS — all tests, including the three new ones.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php lang/en/business_directory.php lang/ne/business_directory.php tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php
git commit -m "feat(business-directory): gate listing creation API by eligibility"
```

---

## Task 4: API — add the `eligibility` block to `show`

**Files:**
- Modify: `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`
- Test: `tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`

- [ ] **Step 1: Write the failing tests**

Add these two methods to `tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`:

```php
    public function test_show_includes_open_eligibility_block_under_default_policy(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/business-listing');

        $response->assertOk()
            ->assertJsonPath('data.eligibility.policy', 'open')
            ->assertJsonPath('data.eligibility.can_register', true)
            ->assertJsonPath('data.eligibility.reason_code', null);
    }

    public function test_show_includes_members_only_eligibility_block_for_non_member(): void
    {
        AppSetting::query()->where('key', 'business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);

        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->getJson('/api/v1/me/business-listing');

        $response->assertOk()
            ->assertJsonPath('data.eligibility.policy', 'members')
            ->assertJsonPath('data.eligibility.can_register', false)
            ->assertJsonPath('data.eligibility.reason_code', 'members_only');
    }
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`
Expected: the two new tests FAIL — `data.eligibility` is missing from the response.

- [ ] **Step 3: Add the eligibility block to `show()`**

In `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php`, add the import near the other `use` statements:

```php
use App\Models\User;
```

Replace the `show()` method body so it always includes `eligibility`:

```php
    public function show(Request $request): JsonResponse
    {
        $listing = $this->currentListing();
        $eligibility = $this->eligibilityPayload($request->user());

        if ($listing === null) {
            return ApiResponse::success([
                'listing' => null,
                'eligibility' => $eligibility,
            ]);
        }

        $listing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success([
            'listing' => (new BusinessListingResource($listing))->resolve($request),
            'eligibility' => $eligibility,
        ]);
    }

    /**
     * Shape the registration-eligibility hint for API clients. `policy` is
     * collapsed to `members` | `open` (the `registered`/`both` stored values
     * both mean "open" to a client).
     *
     * @return array{policy: string, can_register: bool, reason_code: ?string}
     */
    private function eligibilityPayload(?User $user): array
    {
        return [
            'policy' => RegistrationEligibilityResolver::membersOnly() ? 'members' : 'open',
            'can_register' => RegistrationEligibilityResolver::userCanRegister($user),
            'reason_code' => RegistrationEligibilityResolver::reasonCode($user),
        ];
    }
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php`
Expected: PASS — all tests.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php tests/Feature/Api/V1/BusinessDirectory/MyBusinessListingApiTest.php
git commit -m "feat(business-directory): expose eligibility block on my-listing show"
```

---

## Task 5: Web user form — block ineligible new-listing creation

**Files:**
- Modify: `app/Livewire/User/BusinessListing/Form.php`
- Create: `resources/views/livewire/user/business-listing/blocked.blade.php`
- Modify: `lang/en/business_directory.php`, `lang/ne/business_directory.php`
- Test: `tests/Feature/User/BusinessListing/FormTest.php` (create if it does not exist)

The web user form at `GET /you/my-business-listing` aborts 401 without a user, so the gate only needs to handle authenticated-but-ineligible users who have **no existing listing**. When blocked, `render()` returns a separate `blocked` view instead of the form.

- [ ] **Step 1: Write the failing test**

First check whether `tests/Feature/User/BusinessListing/FormTest.php` exists. If it does, add the methods below to it. If not, create it with this content:

```php
<?php

namespace Tests\Feature\User\BusinessListing;

use App\Livewire\User\BusinessListing\Form;
use App\Models\AppSetting;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class FormTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_is_blocked_for_non_member_under_members_only_policy(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $nonMember = User::factory()->create(['is_member' => false]);

        Livewire::actingAs($nonMember, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', true)
            ->assertSee(__('business_directory.member.blocked_title'));
    }

    public function test_form_is_not_blocked_for_member_under_members_only_policy(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);

        Livewire::actingAs($member, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', false);
    }

    public function test_form_is_not_blocked_under_default_open_policy(): void
    {
        $nonMember = User::factory()->create(['is_member' => false]);

        Livewire::actingAs($nonMember, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', false);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test tests/Feature/User/BusinessListing/FormTest.php`
Expected: FAIL — the `registrationBlocked` property does not exist.

- [ ] **Step 3: Add the gate to `Form.php`**

In `app/Livewire/User/BusinessListing/Form.php`, add the import near the other `use` statements:

```php
use App\Support\BusinessDirectory\RegistrationEligibilityResolver;
```

Add a property after `public bool $readonly = false;`:

```php
    public bool $readonly = false;

    public bool $registrationBlocked = false;
```

In `mount()`, after the block that loads `$this->listing` and the `if ($this->listing) { ... }` branch, add:

```php
        if ($this->listing === null && ! RegistrationEligibilityResolver::userCanRegister($user)) {
            $this->registrationBlocked = true;
        }
```

(Place this after the existing `if ($this->listing) { ... }` block so it does not interfere with loading an existing listing.)

- [ ] **Step 4: Short-circuit `render()` to the blocked view**

In `Form.php`, make `render()` return the blocked view first. Change the start of `render()` to:

```php
    public function render(): View
    {
        if ($this->registrationBlocked) {
            return view('livewire.user.business-listing.blocked')
                ->layout('layouts.dashboard');
        }

        // ... existing render body unchanged ...
```

- [ ] **Step 5: Guard `submit()` defensively**

As the first statement inside the `submit()` method body of `Form.php`, add:

```php
        if (RegistrationEligibilityResolver::userCanRegister(auth()->user()) === false) {
            abort(403);
        }
```

This is defense-in-depth — the blocked view exposes no submit control, but `submit()` is a callable Livewire action.

- [ ] **Step 6: Create the blocked view**

Create `resources/views/livewire/user/business-listing/blocked.blade.php`:

```blade
<div class="max-w-xl space-y-4">
    <div class="border border-border bg-surface p-6 space-y-3">
        <h2 class="text-lg font-semibold text-text">
            {{ __('business_directory.member.blocked_title') }}
        </h2>
        <p class="text-sm text-text-muted">
            {{ __('business_directory.member.blocked_body') }}
        </p>
        <a href="{{ route('dashboard.profile.index') }}"
           data-testid="apply-membership-cta"
           class="inline-flex items-center gap-1.5 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-arrow-right"></i>
            {{ __('business_directory.member.blocked_cta') }}
        </a>
    </div>
</div>
```

> Note: the CTA links to `dashboard.profile.index` (`/dashboard/profile`) — the logged-in user's account area. If a dedicated membership-application route exists on the web side, swap the route name. Confirm during implementation; `dashboard.profile.index` is a safe, existing default.

- [ ] **Step 7: Add the lang strings**

In `lang/en/business_directory.php`, inside the `'member' => [` array, add:

```php
        'blocked_title' => 'Business listings are a member benefit',
        'blocked_body' => 'You need to become a member to get your business listed in the directory. Apply for membership to continue.',
        'blocked_cta' => 'Apply for membership',
```

In `lang/ne/business_directory.php`, inside the `'member' => [` array, add:

```php
        'blocked_title' => 'व्यवसाय सूची सदस्यको सुविधा हो',
        'blocked_body' => 'निर्देशिकामा आफ्नो व्यवसाय सूचीकृत गर्न तपाईं सदस्य बन्नुपर्छ। जारी राख्न सदस्यता आवेदन दिनुहोस्।',
        'blocked_cta' => 'सदस्यताका लागि आवेदन दिनुहोस्',
```

- [ ] **Step 8: Run the test to verify it passes**

Run: `php artisan test tests/Feature/User/BusinessListing/FormTest.php`
Expected: PASS — three tests.

- [ ] **Step 9: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Livewire/User/BusinessListing/Form.php resources/views/livewire/user/business-listing/blocked.blade.php lang/en/business_directory.php lang/ne/business_directory.php tests/Feature/User/BusinessListing/FormTest.php
git commit -m "feat(business-directory): block ineligible users from the web listing form"
```

---

## Task 6: Admin create — owner-picker respects the policy

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Create.php`
- Test: `tests/Feature/Admin/BusinessDirectory/CreateTest.php`

The picker currently **hardcodes** `->where('is_member', true)` in `render()`. Make that filter conditional: keep it under the `members` policy, drop it under the open policy.

- [ ] **Step 1: Write the failing tests**

Add these two methods to `tests/Feature/Admin/BusinessDirectory/CreateTest.php`:

```php
    public function test_owner_picker_lists_only_members_under_members_policy(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->actingAsAdminWithModeratePermission();

        $ids = Livewire::test(Create::class)
            ->viewData('eligibleUsers')
            ->pluck('id');

        $this->assertTrue($ids->contains($member->id));
        $this->assertFalse($ids->contains($nonMember->id));
    }

    public function test_owner_picker_lists_all_users_under_open_policy(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['registration_eligibility' => 'both'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->actingAsAdminWithModeratePermission();

        $ids = Livewire::test(Create::class)
            ->viewData('eligibleUsers')
            ->pluck('id');

        $this->assertTrue($ids->contains($member->id));
        $this->assertTrue($ids->contains($nonMember->id));
    }
```

> Note: `CreateTest` already mounts the component as a permitted admin somewhere (it tests `business_directory.moderate`). Read the file and reuse its existing admin-acting helper. If the helper is named differently than `actingAsAdminWithModeratePermission()`, use the real name in both new tests. If there is no reusable helper, copy the exact `actingAs(..., 'admin')` + permission-granting setup from the file's existing passing test that successfully mounts `Create`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/Admin/BusinessDirectory/CreateTest.php`
Expected: `test_owner_picker_lists_all_users_under_open_policy` FAILS — the non-member is excluded by the hardcoded `is_member` filter.

- [ ] **Step 3: Make the filter conditional**

In `app/Livewire/Admin/BusinessDirectory/Create.php`, add the import near the other `use` statements:

```php
use App\Support\BusinessDirectory\RegistrationEligibilityResolver;
```

In `render()`, replace the `$eligibleUsers = User::query()...` block with:

```php
        $ownerQuery = User::query()
            ->whereDoesntHave('businessListing')
            ->orderBy('name');

        if (RegistrationEligibilityResolver::membersOnly()) {
            $ownerQuery->where('is_member', true);
        }

        /** @var Collection<int, User> $eligibleUsers */
        $eligibleUsers = $ownerQuery->get(['id', 'name', 'email']);
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Admin/BusinessDirectory/CreateTest.php`
Expected: PASS — all tests, including the two new ones.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Livewire/Admin/BusinessDirectory/Create.php tests/Feature/Admin/BusinessDirectory/CreateTest.php
git commit -m "feat(business-directory): admin owner-picker respects eligibility policy"
```

---

## Task 7: Sync the API tester seeder

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

Per the repo's non-negotiable API-tester-sync rule, the changed `me/business-listing` endpoints need updated descriptions. No routes are added or removed — only descriptions change.

- [ ] **Step 1: Update the `show` description**

In `database/seeders/ApiEndpointDescriptionsSeeder.php`, find the entry `['method' => 'GET', 'uri' => 'api/v1/me/business-listing', ...]` and replace its `description` value with:

```php
             'description' => "## Show my business listing\n\nReturns the authenticated user's single business listing (the schema enforces `unique(user_id)` on `business_listings`). Returns `{ listing: null }` when the user has not submitted one yet.\n\nAlways includes an `eligibility` block — `{ policy: \"members\"|\"open\", can_register: bool, reason_code: \"members_only\"|null }` — reflecting the tenant's `business_directory.registration_eligibility` setting, so clients can gate the \"register your business\" entry point.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `business_directory`."],
```

- [ ] **Step 2: Update the `store` description**

Find the entry `['method' => 'POST', 'uri' => 'api/v1/me/business-listing', ...]` and replace its `description` value with:

```php
             'description' => "## Submit my business listing\n\nCreates a new listing for the authenticated user. Status starts as `pending` (or `active` if the tenant has auto-approve enabled). Returns `409 ALREADY_EXISTS` if the user already owns one — use PATCH to update or DELETE first.\n\nWhen the tenant's `business_directory.registration_eligibility` setting is `members`, non-members receive `403 REGISTRATION_NOT_ELIGIBLE`.\n\n**Body:** `business_name`, `phone_primary`, `category_id`, `province_id`/`district_id`/`local_level_id` (depth driven by `app_settings.business_directory.location_required_depth`), optional `gps_lat`/`gps_lng` (only when `gps_enabled`), and `fields: [{ field_definition_id, value_text|value_number|value_image }]`. Send as `multipart/form-data` if any field is an image.\n\n**Errors:** `401`, `403`, `409`, `422`."],
```

- [ ] **Step 3: Run the sync commands**

Run: `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`
Expected: both commands succeed; the seeder is idempotent.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "docs(api): sync business listing endpoint descriptions for eligibility"
```

---

## Task 8: Full verification

- [ ] **Step 1: Run the whole business-directory test surface**

Run:
```bash
php artisan test tests/Feature/BusinessDirectory tests/Feature/Admin/BusinessDirectory tests/Feature/Api/V1/BusinessDirectory tests/Feature/User/BusinessListing
```
Expected: all green.

- [ ] **Step 2: Run Pint on the changed files**

Run: `vendor/bin/pint app/Support/BusinessDirectory app/Livewire/Admin/BusinessDirectory app/Livewire/User/BusinessListing app/Http/Controllers/Api/V1/BusinessDirectory`
Expected: no style violations (or auto-fixed). If Pint changes files, commit them:

```bash
[ "$(git branch --show-current)" = "feature/biz-directory-eligibility" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add -u app/Support/BusinessDirectory app/Livewire/Admin/BusinessDirectory app/Livewire/User/BusinessListing app/Http/Controllers/Api/V1/BusinessDirectory
git commit -m "style: pint fixes for business directory eligibility"
```

- [ ] **Step 3: Manual smoke check (optional but recommended)**

Run `composer dev`, log into the admin panel, open the Business Directory settings tab, set "Who can register a business" to "Members only", save. Log into the web app as a non-member and visit `/you/my-business-listing` — confirm the blocked card with the "Apply for membership" CTA renders. Set the policy back to "Both" and confirm the form renders normally.

---

## Self-Review (completed during planning)

- **Spec coverage:** §"The setting" → Task 1+2. §"RegistrationEligibilityResolver" → Task 1. §"Settings.php + blade" → Task 2. §"StoreMyBusinessListingRequest" gate → Task 3 (implemented in the controller for envelope fidelity, which the spec explicitly anticipates). §"show()" eligibility block → Task 4. §"Form.php" → Task 5. §"Create.php" → Task 6. §"Localization + API tester sync" → Tasks 2/3/5/7. §"Testing" → tests in every task + Task 8. No spec requirement is unaddressed within Phase A.
- **Placeholder scan:** none — every step has concrete code or commands.
- **Type consistency:** `RegistrationEligibilityResolver::policy()` / `membersOnly()` / `userCanRegister()` / `reasonCode()` are used with identical signatures across Tasks 1, 3, 4, 5, 6. The stored setting key `registration_eligibility` is identical everywhere. The API `eligibility` keys (`policy`, `can_register`, `reason_code`) match between Task 4's implementation and its tests.
- **Two notes carried for the implementer:** (1) the `MyBusinessListingApiTest` payload helper must match that file's existing create-test approach; (2) the `CreateTest` admin-acting helper name must match the file's existing helper. Both are flagged inline.

---

## Phase B handoff — NCDA mobile (separate plan)

Phase B is **not** in this plan by design. After Phase A merges to `main` and deploys (so the `eligibility` block and `403 REGISTRATION_NOT_ELIGIBLE` are live and probeable), create the NCDA mobile plan:

1. Create a worktree in `fewaoms_clients_apps/ncda` on branch `feature/business-directory-eligibility` off NCDA `main`.
2. Follow the NCDA `AGENTS.md` workflow: READ → **PROBE the live API** (`GET /api/v1/me/business-listing`, confirm the `eligibility` block shape) → FINDINGS → PLAN → IMPLEMENT → TEST.
3. Scope of the mobile change (from the design spec): parse the `eligibility` block in the `lib/features/businesses/` repository/model; hold `canRegister` + `reasonCode` in the cubit/state; render the "Register your business" entry point as **visible but disabled** when `canRegister == false`, with a message and an "Apply for membership" button into the existing membership flow; add en/ne ARB keys; add cubit/repo parsing tests and a widget test.

This keeps the two repos isolated, matches the spec's web-first sequencing, and respects the NCDA probe-first workflow.
