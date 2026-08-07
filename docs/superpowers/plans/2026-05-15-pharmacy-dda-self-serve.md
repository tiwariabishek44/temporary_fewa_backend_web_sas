# Pharmacy DDA Info — Member Self-Serve + Admin Management — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let pharmacy members add/edit their DDA license + pharmacist-in-charge name from the NCDA mobile You page (and from the ADR blocker page as a deep-link), with a matching admin tab in the tenant Member detail page. Auto-unlocks ADR reporting on save.

**Architecture:** A single `MemberPharmacyDdaService` is the only writer to `PharmacyDdaInfo`. Both the new `/api/v1/me/pharmacy-dda` REST endpoint (consumed by the Flutter app) and the new Livewire admin tab call into it. `PharmacyEligibilityService` is untouched — it already keys on `dda_license_no` presence, so eligibility flips automatically when a member saves.

**Tech Stack:** Laravel 12 + Livewire 3 + Sanctum (web), Flutter + flutter_bloc + dio (NCDA mobile), MySQL.

**Branch (web):** `feature/business-directory-admin-create` (worktree `web/.worktrees/bd-admin-create`).
**Branch (NCDA mobile):** `feature/business-directory-admin-create` (created in Task M0).

**Spec:** `docs/superpowers/specs/2026-05-15-pharmacy-dda-self-serve-design.md`.

---

## File map

### Web (Laravel) — `web/.worktrees/bd-admin-create/`

**Create:**
- `app/Services/Members/MemberPharmacyDdaService.php`
- `app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php`
- `app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php`
- `app/Http/Resources/Api/V1/PharmacyDdaResource.php`
- `resources/views/livewire/admin/membership/partials/_member-form-pharmacy-dda.blade.php`
- `tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php`
- `tests/Feature/Api/V1/Me/PharmacyDdaTest.php`
- `tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php`
- `tests/Feature/Admin/Membership/MemberFormPharmacyDdaTabTest.php`

**Modify:**
- `routes/tenant-api.php` — add 2 routes inside the existing `auth:sanctum` group.
- `database/seeders/ApiEndpointDescriptionsSeeder.php` — add 2 entries (GET + PATCH).
- `app/Livewire/Admin/Membership/MemberForm.php` — add props, hydration, action.
- `resources/views/livewire/admin/membership/member-form.blade.php` — register new tab + include partial.

### Mobile (NCDA Flutter) — `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/fewaoms_clients_apps/ncda/`

**Create:**
- `lib/features/pharmacy_dda/data/models/pharmacy_dda_info.dart`
- `lib/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart`
- `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart`
- `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart`
- `lib/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart`
- `lib/features/you/widgets/pharmacy_dda_entry_tile.dart`
- `test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart`
- `test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart`
- `test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart`
- `test/features/you/widgets/pharmacy_dda_entry_tile_test.dart`

**Modify:**
- `lib/features/you/view/you_page.dart` — insert tile between `_BusinessesEntryTile` and `YouSignOutButton`.
- `lib/features/adr/presentation/pages/adr_eligibility_blocked_page.dart` — new hint copy + CTA for `NO_DDA_LICENSE`.
- `lib/l10n/app_en.arb` and `lib/l10n/app_ne.arb` — add new keys.
- `test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart` (if exists) or new.

---

## Task ordering rationale

Web tasks W1–W6 finish first to expose the API + admin surface. Mobile tasks M0–M7 then consume the API. The integration test (W3) catches the cross-cutting eligibility regression before mobile starts. Each task is independently committable.

---

## Task W1: Service `MemberPharmacyDdaService` (TDD)

**Files:**
- Create: `app/Services/Members/MemberPharmacyDdaService.php`
- Test: `tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php`

- [ ] **Step 1: Write failing tests**

Create `tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php`:

```php
<?php

namespace Tests\Unit\Services\Members;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use App\Services\Members\MemberPharmacyDdaService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberPharmacyDdaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_null_when_no_row_exists(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $service = new MemberPharmacyDdaService();

        $this->assertNull($service->get($member));
    }

    public function test_get_returns_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-100',
            'pharmacist_in_charge_name' => 'Ram Sharma',
        ]);

        $info = (new MemberPharmacyDdaService())->get($member);

        $this->assertNotNull($info);
        $this->assertSame('DDA-100', $info->dda_license_no);
        $this->assertSame('Ram Sharma', $info->pharmacist_in_charge_name);
    }

    public function test_upsert_creates_new_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $info = (new MemberPharmacyDdaService())->upsert($member, [
            'dda_license_no' => 'DDA-200',
            'pharmacist_in_charge_name' => 'Sita Rai',
        ]);

        $this->assertSame('DDA-200', $info->dda_license_no);
        $this->assertSame('Sita Rai', $info->pharmacist_in_charge_name);
        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-200',
        ]);
    }

    public function test_upsert_updates_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'pharmacist_in_charge_name' => 'Old Name',
            'pharmacist_in_charge_phone' => '9800000000',
        ]);

        $info = (new MemberPharmacyDdaService())->upsert($member, [
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New Name',
        ]);

        $this->assertSame('DDA-NEW', $info->dda_license_no);
        $this->assertSame('New Name', $info->pharmacist_in_charge_name);
        // Phone stays untouched — form does not pass it.
        $this->assertSame('9800000000', $info->pharmacist_in_charge_phone);
        $this->assertSame(1, PharmacyDdaInfo::where('member_id', $member->id)->count());
    }

    public function test_upsert_accepts_null_pharmacist_name(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $info = (new MemberPharmacyDdaService())->upsert($member, [
            'dda_license_no' => 'DDA-300',
            'pharmacist_in_charge_name' => null,
        ]);

        $this->assertSame('DDA-300', $info->dda_license_no);
        $this->assertNull($info->pharmacist_in_charge_name);
    }
}
```

- [ ] **Step 2: Run tests, verify they fail**

```bash
cd web/.worktrees/bd-admin-create
php artisan test --filter=MemberPharmacyDdaServiceTest
```

Expected: 5 failing — `Class "App\Services\Members\MemberPharmacyDdaService" not found`.

- [ ] **Step 3: Write the service**

Create `app/Services/Members/MemberPharmacyDdaService.php`:

```php
<?php

namespace App\Services\Members;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;

class MemberPharmacyDdaService
{
    public function get(Member $member): ?PharmacyDdaInfo
    {
        return $member->pharmacyDdaInfo()->first();
    }

    /**
     * @param  array{dda_license_no: string, pharmacist_in_charge_name?: ?string}  $data
     */
    public function upsert(Member $member, array $data): PharmacyDdaInfo
    {
        $attributes = ['dda_license_no' => $data['dda_license_no']];

        if (array_key_exists('pharmacist_in_charge_name', $data)) {
            $attributes['pharmacist_in_charge_name'] = $data['pharmacist_in_charge_name'];
        }

        return PharmacyDdaInfo::updateOrCreate(
            ['member_id' => $member->id],
            $attributes,
        );
    }
}
```

- [ ] **Step 4: Run tests, verify they pass**

```bash
php artisan test --filter=MemberPharmacyDdaServiceTest
```

Expected: 5 passing.

- [ ] **Step 5: Pint + commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint app/Services/Members/MemberPharmacyDdaService.php tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php
git add app/Services/Members/MemberPharmacyDdaService.php tests/Unit/Services/Members/MemberPharmacyDdaServiceTest.php
git commit -m "feat(pharmacy-dda): MemberPharmacyDdaService for upsert/get

Single-writer service for sector_pharma_dda_info. Both the upcoming
/api/v1/me/pharmacy-dda controller and the admin Livewire tab will
route writes through this so eligibility logic stays consistent.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task W2: API surface — controller, request, resource, routes, seeder (TDD)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php`
- Create: `app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php`
- Create: `app/Http/Resources/Api/V1/PharmacyDdaResource.php`
- Create: `tests/Feature/Api/V1/Me/PharmacyDdaTest.php`
- Modify: `routes/tenant-api.php` — add GET + PATCH routes
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php` — add 2 entries

- [ ] **Step 1: Write the failing feature test**

Create `tests/Feature/Api/V1/Me/PharmacyDdaTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Me;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PharmacyDdaTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_null_when_no_row_exists(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);
    }

    public function test_show_returns_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-100',
            'pharmacist_in_charge_name' => 'Ram Sharma',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pharmacy-dda');

        $response->assertOk()
            ->assertJsonPath('data.dda_license_no', 'DDA-100')
            ->assertJsonPath('data.pharmacist_in_charge_name', 'Ram Sharma');
    }

    public function test_update_creates_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-200',
            'pharmacist_in_charge_name' => 'Sita Rai',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.dda_license_no', 'DDA-200')
            ->assertJsonPath('data.pharmacist_in_charge_name', 'Sita Rai');

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-200',
        ]);
    }

    public function test_update_updates_existing_row(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-OLD',
            'pharmacist_in_charge_name' => 'Old',
        ]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New',
        ])->assertOk();

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New',
        ]);
        $this->assertSame(1, PharmacyDdaInfo::where('member_id', $member->id)->count());
    }

    public function test_update_requires_dda_license_no(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'pharmacist_in_charge_name' => 'Only Name',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['dda_license_no']);
    }

    public function test_update_rejects_oversized_values(): void
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/pharmacy-dda', [
            'dda_license_no' => str_repeat('A', 65),
            'pharmacist_in_charge_name' => str_repeat('N', 256),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['dda_license_no', 'pharmacist_in_charge_name']);
    }

    public function test_unauthenticated_show_returns_401(): void
    {
        $this->getJson('/api/v1/me/pharmacy-dda')->assertStatus(401);
    }

    public function test_unauthenticated_update_returns_401(): void
    {
        $this->patchJson('/api/v1/me/pharmacy-dda', ['dda_license_no' => 'X'])->assertStatus(401);
    }

    public function test_non_member_user_receives_404(): void
    {
        $user = User::factory()->create(); // no Member row

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/pharmacy-dda')
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }
}
```

- [ ] **Step 2: Run the failing test**

```bash
php artisan test --filter=PharmacyDdaTest
```

Expected: all failing — 404 on the new routes.

- [ ] **Step 3: Create the form request**

Create `app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php`:

```php
<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Http\Requests\Api\BaseApiRequest;

class UpdatePharmacyDdaRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dda_license_no' => ['required', 'string', 'max:64'],
            'pharmacist_in_charge_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
```

- [ ] **Step 4: Create the resource**

Create `app/Http/Resources/Api/V1/PharmacyDdaResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PharmacyDdaInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read PharmacyDdaInfo $resource
 */
class PharmacyDdaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'dda_license_no' => $this->resource->dda_license_no,
            'pharmacist_in_charge_name' => $this->resource->pharmacist_in_charge_name,
            'updated_at' => optional($this->resource->updated_at)->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 5: Create the controller**

Create `app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdatePharmacyDdaRequest;
use App\Http\Resources\Api\V1\PharmacyDdaResource;
use App\Services\Members\MemberPharmacyDdaService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacyDdaController extends Controller
{
    public function __construct(private readonly MemberPharmacyDdaService $service)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $member = $request->user()->member;
        if ($member === null) {
            return ApiResponse::error('NOT_PHARMACY_MEMBER', 'Pharmacy member profile required.', 404);
        }

        $info = $this->service->get($member);

        return ApiResponse::success($info === null ? null : (new PharmacyDdaResource($info))->resolve());
    }

    public function update(UpdatePharmacyDdaRequest $request): JsonResponse
    {
        $member = $request->user()->member;
        if ($member === null) {
            return ApiResponse::error('NOT_PHARMACY_MEMBER', 'Pharmacy member profile required.', 404);
        }

        $info = $this->service->upsert($member, $request->validated());

        return ApiResponse::success((new PharmacyDdaResource($info))->resolve());
    }
}
```

- [ ] **Step 6: Register routes**

Open `routes/tenant-api.php`. Find the line that registers `me/profile` (around line 322). Below the `me/password` line, before the `business-listing` block, add:

```php
        Route::get('me/pharmacy-dda', [\App\Http\Controllers\Api\V1\Me\PharmacyDdaController::class, 'show'])
            ->name('api.v1.me.pharmacy-dda.show');
        Route::patch('me/pharmacy-dda', [\App\Http\Controllers\Api\V1\Me\PharmacyDdaController::class, 'update'])
            ->name('api.v1.me.pharmacy-dda.update');
```

- [ ] **Step 7: Add API tester seeder entries**

Open `database/seeders/ApiEndpointDescriptionsSeeder.php`. Find the entry for `'api/v1/me/profile'` (around line 726). Below the `me/password` entry, add (matching the surrounding array shape):

```php
            ['method' => 'GET', 'uri' => 'api/v1/me/pharmacy-dda',
             'description' => "## Show my pharmacy DDA info\n\nReturns the authenticated pharmacy member's DDA license and pharmacist-in-charge name. `data` is `null` when the member has not yet provided this info.\n\n**Response:** `data` = `{ dda_license_no, pharmacist_in_charge_name, updated_at }` or `null`.\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `404` (`NOT_PHARMACY_MEMBER`)."],
            ['method' => 'PATCH', 'uri' => 'api/v1/me/pharmacy-dda',
             'description' => "## Upsert my pharmacy DDA info\n\nCreates or updates the authenticated pharmacy member's DDA license and pharmacist-in-charge name. Saving a non-empty `dda_license_no` immediately unlocks `/api/v1/adr/*` reporting for this member (no admin approval required).\n\n**Body (JSON):**\n- `dda_license_no` *(required string, max 64)*\n- `pharmacist_in_charge_name` *(nullable string, max 255)*\n\n**Response:** `data` = full `PharmacyDdaResource`.\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `404` (`NOT_PHARMACY_MEMBER`), `422` (validation)."],
```

- [ ] **Step 8: Run apis:sync and re-seed**

```bash
php artisan apis:sync
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

Expected: no errors. New rows appear in `api_endpoints` table.

- [ ] **Step 9: Run the feature test, verify all pass**

```bash
php artisan test --filter=PharmacyDdaTest
```

Expected: 9 passing.

- [ ] **Step 10: Pint + commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint \
  app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php \
  app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php \
  app/Http/Resources/Api/V1/PharmacyDdaResource.php \
  tests/Feature/Api/V1/Me/PharmacyDdaTest.php
git add \
  app/Http/Controllers/Api/V1/Me/PharmacyDdaController.php \
  app/Http/Requests/Api/V1/Me/UpdatePharmacyDdaRequest.php \
  app/Http/Resources/Api/V1/PharmacyDdaResource.php \
  tests/Feature/Api/V1/Me/PharmacyDdaTest.php \
  routes/tenant-api.php \
  database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "feat(pharmacy-dda): GET/PATCH /api/v1/me/pharmacy-dda

Singleton resource API for the authenticated pharmacy member to read
and upsert their DDA license + pharmacist-in-charge name. Routes
through MemberPharmacyDdaService. Non-pharmacy users get 404
NOT_PHARMACY_MEMBER. API tester seeder entries added in same commit
per repo rule.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task W3: ADR eligibility regression test

**Files:**
- Create: `tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php`

This test pins the contract that saving the license auto-unlocks ADR. If a future change to `PharmacyEligibilityService` accidentally requires a verification step, this test fails and the spec gets revisited deliberately.

- [ ] **Step 1: Write the test**

Create `tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php`:

```php
<?php

namespace Tests\Feature\Adr;

use App\Models\Member;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EligibilityClearsAfterDdaUpsertTest extends TestCase
{
    use RefreshDatabase;

    public function test_pharmacy_member_unlocks_adr_after_saving_dda_license(): void
    {
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        // Pre-condition: blocked with NO_DDA_LICENSE.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason_code', 'NO_DDA_LICENSE');

        // Action: save DDA info via the new endpoint.
        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me/pharmacy-dda', [
                'dda_license_no' => 'DDA-AUTOFLIP',
                'pharmacist_in_charge_name' => 'Tester',
            ])
            ->assertOk();

        // Post-condition: eligible without any admin action.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/adr/eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.pharmacy.dda_license_no', 'DDA-AUTOFLIP');
    }
}
```

- [ ] **Step 2: Run the test, verify it passes**

```bash
php artisan test --filter=EligibilityClearsAfterDdaUpsertTest
```

Expected: 1 passing. (If the existing `Member` factory does not set the user as a pharmacy member, inspect `database/factories/MemberFactory.php` and add the necessary attribute to the factory call — but do NOT modify `PharmacyEligibilityService`.)

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php
git add tests/Feature/Adr/EligibilityClearsAfterDdaUpsertTest.php
git commit -m "test(adr): pin auto-unlock contract after DDA upsert

PharmacyEligibilityService keys on dda_license_no presence today, so
saving the license must auto-flip eligible:false -> eligible:true with
no admin action. This regression test makes that contract explicit.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task W4: Admin Livewire — Pharmacy DDA tab on MemberForm (TDD)

**Files:**
- Modify: `app/Livewire/Admin/Membership/MemberForm.php`
- Modify: `resources/views/livewire/admin/membership/member-form.blade.php`
- Create: `resources/views/livewire/admin/membership/partials/_member-form-pharmacy-dda.blade.php`
- Create: `tests/Feature/Admin/Membership/MemberFormPharmacyDdaTabTest.php`

- [ ] **Step 1: Write failing Livewire test**

Create `tests/Feature/Admin/Membership/MemberFormPharmacyDdaTabTest.php`:

```php
<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberFormPharmacyDdaTabTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $this->actingAs($admin, 'admin');
        return $admin;
    }

    public function test_tab_hydrates_existing_values(): void
    {
        $this->actingAdmin();
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        PharmacyDdaInfo::create([
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-EXIST',
            'pharmacist_in_charge_name' => 'Existing Name',
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->assertSet('activeTab', 'pharmacy-dda')
            ->assertSet('ddaLicenseNo', 'DDA-EXIST')
            ->assertSet('pharmacistInChargeName', 'Existing Name');
    }

    public function test_save_creates_row(): void
    {
        $this->actingAdmin();
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', 'DDA-NEW')
            ->set('pharmacistInChargeName', 'New Pharm')
            ->call('savePharmacyDda')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sector_pharma_dda_info', [
            'member_id' => $member->id,
            'dda_license_no' => 'DDA-NEW',
            'pharmacist_in_charge_name' => 'New Pharm',
        ]);
    }

    public function test_save_requires_dda_license_no(): void
    {
        $this->actingAdmin();
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'pharmacy-dda')
            ->set('ddaLicenseNo', '')
            ->call('savePharmacyDda')
            ->assertHasErrors(['ddaLicenseNo' => 'required']);
    }
}
```

- [ ] **Step 2: Run the failing test**

```bash
php artisan test --filter=MemberFormPharmacyDdaTabTest
```

Expected: 3 failing — `Property [ddaLicenseNo] not found` / `Method [savePharmacyDda] does not exist`.

- [ ] **Step 3: Modify the Livewire component**

Open `app/Livewire/Admin/Membership/MemberForm.php`.

**Add use statement** at the top of the class file (with other `use App\Services\...` lines, or add a new group):

```php
use App\Services\Members\MemberPharmacyDdaService;
```

**Add public props** (next to `$activeTab` and other public props near line 42-65):

```php
    public ?string $ddaLicenseNo = null;

    public ?string $pharmacistInChargeName = null;
```

**Add hydration** at the end of `mount()` (after the existing GPS lines around line 112):

```php
        $dda = $this->member->pharmacyDdaInfo()->first();
        $this->ddaLicenseNo = $dda?->dda_license_no;
        $this->pharmacistInChargeName = $dda?->pharmacist_in_charge_name;
```

**Re-hydrate when tab is opened** — replace the existing `setTab` method (around line 115) with:

```php
    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;

        if ($tab === 'pharmacy-dda') {
            $dda = $this->member->pharmacyDdaInfo()->first();
            $this->ddaLicenseNo = $dda?->dda_license_no;
            $this->pharmacistInChargeName = $dda?->pharmacist_in_charge_name;
        }
    }
```

**Add the save action** (place it next to `saveLocation()` — around line 160-200; pick a location after `saveLocation` body and before `render()`):

```php
    public function savePharmacyDda(): void
    {
        $validated = $this->validate([
            'ddaLicenseNo' => ['required', 'string', 'max:64'],
            'pharmacistInChargeName' => ['nullable', 'string', 'max:255'],
        ]);

        app(MemberPharmacyDdaService::class)->upsert($this->member, [
            'dda_license_no' => $validated['ddaLicenseNo'],
            'pharmacist_in_charge_name' => $validated['pharmacistInChargeName'] ?? null,
        ]);

        $this->toastSuccess(__('Pharmacy DDA info saved.'));
    }
```

- [ ] **Step 4: Add the tab button + partial include in the blade view**

Open `resources/views/livewire/admin/membership/member-form.blade.php`. Find the existing tab block (around line 110, `wire:click="setTab(...)"`). Add a button for the new tab adjacent to the existing tabs, using the same Tailwind classes as siblings (copy a sibling button structure). The button label is `__('Pharmacy DDA')` and the tab key is `'pharmacy-dda'`.

Then, where tab content panels render (look for `@if($activeTab === '...')` or `@switch($activeTab)` blocks), add:

```blade
@if($activeTab === 'pharmacy-dda')
    @include('livewire.admin.membership.partials._member-form-pharmacy-dda')
@endif
```

(If the existing tabs use a registry array like `$tabs = ['overview' => ..., 'documents' => ...]`, add `'pharmacy-dda' => __('Pharmacy DDA')` to it — match whichever pattern the file uses.)

- [ ] **Step 5: Create the partial**

Create `resources/views/livewire/admin/membership/partials/_member-form-pharmacy-dda.blade.php`:

```blade
<div class="space-y-4">
    <div>
        <h3 class="text-lg font-semibold text-text">{{ __('Pharmacy DDA info') }}</h3>
        <p class="mt-1 text-sm text-text-muted">
            {{ __('DDA license number is required for the member to submit ADR reports from the mobile app.') }}
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block">
            <span class="text-sm font-medium text-text">{{ __('DDA license number') }}</span>
            <input type="text"
                   wire:model.defer="ddaLicenseNo"
                   maxlength="64"
                   class="mt-1 block w-full rounded-none border border-border bg-white px-3 py-2 text-text shadow-none focus:border-brand-primary focus:outline-none">
            @error('ddaLicenseNo')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </label>

        <label class="block">
            <span class="text-sm font-medium text-text">{{ __('Pharmacist in charge — name') }}</span>
            <input type="text"
                   wire:model.defer="pharmacistInChargeName"
                   maxlength="255"
                   class="mt-1 block w-full rounded-none border border-border bg-white px-3 py-2 text-text shadow-none focus:border-brand-primary focus:outline-none">
            @error('pharmacistInChargeName')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </label>
    </div>

    <div class="flex justify-end">
        <button type="button"
                wire:click="savePharmacyDda"
                wire:loading.attr="disabled"
                class="inline-flex items-center bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark disabled:opacity-60">
            <span wire:loading.remove wire:target="savePharmacyDda">{{ __('Save DDA info') }}</span>
            <span wire:loading wire:target="savePharmacyDda">{{ __('Saving…') }}</span>
        </button>
    </div>
</div>
```

Note: classes use tenant-admin design tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges via `rounded-none`) per the project rule.

- [ ] **Step 6: Run the Livewire test, verify it passes**

```bash
php artisan test --filter=MemberFormPharmacyDdaTabTest
```

Expected: 3 passing.

- [ ] **Step 7: Pint + commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
vendor/bin/pint \
  app/Livewire/Admin/Membership/MemberForm.php \
  tests/Feature/Admin/Membership/MemberFormPharmacyDdaTabTest.php
git add \
  app/Livewire/Admin/Membership/MemberForm.php \
  resources/views/livewire/admin/membership/member-form.blade.php \
  resources/views/livewire/admin/membership/partials/_member-form-pharmacy-dda.blade.php \
  tests/Feature/Admin/Membership/MemberFormPharmacyDdaTabTest.php
git commit -m "feat(pharmacy-dda): admin tab on MemberForm

Adds 'Pharmacy DDA' tab inside the existing Member detail form. Reads
and writes through MemberPharmacyDdaService so behavior matches the
API surface. Uses tenant-admin design tokens.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task W5: Run full web test suite, push branch

- [ ] **Step 1: Run the full suite**

```bash
cd web/.worktrees/bd-admin-create
composer test
```

Expected: all green. If anything unrelated fails, do NOT fix in this PR — note it and continue.

- [ ] **Step 2: Push**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git push origin feature/business-directory-admin-create
```

---

## Task M0: Create matching NCDA mobile branch

- [ ] **Step 1: Create + switch the branch**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/fewaoms_clients_apps/ncda
git fetch origin
git switch -c feature/business-directory-admin-create origin/main
```

Expected: new branch tracking from `main`.

- [ ] **Step 2: Verify clean tree**

```bash
git status -sb
```

Expected: `## feature/business-directory-admin-create` with no working changes.

---

## Task M1: Model `PharmacyDdaInfo` (TDD)

**Files:**
- Create: `lib/features/pharmacy_dda/data/models/pharmacy_dda_info.dart`
- Create: `test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart`

- [ ] **Step 1: Write failing tests**

Create `test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('PharmacyDdaInfo.fromJson', () {
    test('parses a populated record', () {
      final info = PharmacyDdaInfo.fromJson({
        'dda_license_no': 'DDA-100',
        'pharmacist_in_charge_name': 'Ram',
        'updated_at': '2026-05-15T10:30:00Z',
      });

      expect(info.ddaLicenseNo, 'DDA-100');
      expect(info.pharmacistInChargeName, 'Ram');
      expect(info.updatedAt, DateTime.parse('2026-05-15T10:30:00Z'));
    });

    test('handles null pharmacist name', () {
      final info = PharmacyDdaInfo.fromJson({
        'dda_license_no': 'DDA-200',
        'pharmacist_in_charge_name': null,
        'updated_at': null,
      });

      expect(info.ddaLicenseNo, 'DDA-200');
      expect(info.pharmacistInChargeName, isNull);
      expect(info.updatedAt, isNull);
    });
  });

  test('PharmacyDdaInfo equality', () {
    final a = PharmacyDdaInfo(ddaLicenseNo: 'X', pharmacistInChargeName: 'N');
    final b = PharmacyDdaInfo(ddaLicenseNo: 'X', pharmacistInChargeName: 'N');
    final c = PharmacyDdaInfo(ddaLicenseNo: 'Y', pharmacistInChargeName: 'N');
    expect(a, equals(b));
    expect(a, isNot(equals(c)));
  });
}
```

- [ ] **Step 2: Run the failing test**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/fewaoms_clients_apps/ncda
flutter test test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart
```

Expected: build error — `Target of URI doesn't exist`.

- [ ] **Step 3: Create the model**

Create `lib/features/pharmacy_dda/data/models/pharmacy_dda_info.dart`:

```dart
import 'package:equatable/equatable.dart';

/// Mobile model for /api/v1/me/pharmacy-dda response `data`.
class PharmacyDdaInfo extends Equatable {
  const PharmacyDdaInfo({
    required this.ddaLicenseNo,
    this.pharmacistInChargeName,
    this.updatedAt,
  });

  factory PharmacyDdaInfo.fromJson(Map<String, dynamic> json) {
    final updatedRaw = json['updated_at'] as String?;
    return PharmacyDdaInfo(
      ddaLicenseNo: json['dda_license_no'] as String? ?? '',
      pharmacistInChargeName: json['pharmacist_in_charge_name'] as String?,
      updatedAt: updatedRaw == null ? null : DateTime.tryParse(updatedRaw),
    );
  }

  final String ddaLicenseNo;
  final String? pharmacistInChargeName;
  final DateTime? updatedAt;

  Map<String, dynamic> toUpdateBody() => {
        'dda_license_no': ddaLicenseNo,
        'pharmacist_in_charge_name': pharmacistInChargeName,
      };

  @override
  List<Object?> get props => [ddaLicenseNo, pharmacistInChargeName, updatedAt];
}
```

- [ ] **Step 4: Run the test, verify pass**

```bash
flutter test test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart
```

Expected: 3 passing.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/pharmacy_dda/data/models/pharmacy_dda_info.dart \
  test/features/pharmacy_dda/data/models/pharmacy_dda_info_test.dart
git commit -m "feat(pharmacy-dda): mobile PharmacyDdaInfo model

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M2: Repository (TDD with mocked client)

**Files:**
- Create: `lib/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart`
- Create: `test/features/pharmacy_dda/data/repositories/pharmacy_dda_repository_test.dart`

- [ ] **Step 1: Inspect an existing repository to copy the ApiClient pattern**

```bash
ls lib/features/businesses/data/repositories/ 2>/dev/null
head -80 lib/features/businesses/data/repositories/businesses_repository.dart 2>/dev/null
```

(If the file is named differently, adapt — the goal is to use the same `ApiClient`/dio singleton + envelope-unwrap pattern. The repo's envelope helper is `lib/core/api/api_response_envelope.dart` or similar — confirm before importing.)

- [ ] **Step 2: Write failing tests**

Create `test/features/pharmacy_dda/data/repositories/pharmacy_dda_repository_test.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';

class _MockDio extends Mock implements Dio {}

class _FakeRequestOptions extends Fake implements RequestOptions {}

void main() {
  setUpAll(() {
    registerFallbackValue(_FakeRequestOptions());
  });

  group('PharmacyDdaRepository', () {
    late _MockDio dio;
    late HttpPharmacyDdaRepository repo;

    setUp(() {
      dio = _MockDio();
      repo = HttpPharmacyDdaRepository(dio: dio);
    });

    test('fetch returns null when API responds with data:null', () async {
      when(() => dio.get<Map<String, dynamic>>('/api/v1/me/pharmacy-dda'))
          .thenAnswer((_) async => Response<Map<String, dynamic>>(
                requestOptions: RequestOptions(path: ''),
                data: {'success': true, 'data': null, 'meta': {}, 'errors': []},
                statusCode: 200,
              ));

      final result = await repo.fetch();

      expect(result, isNull);
    });

    test('fetch returns model when API responds with populated data', () async {
      when(() => dio.get<Map<String, dynamic>>('/api/v1/me/pharmacy-dda'))
          .thenAnswer((_) async => Response<Map<String, dynamic>>(
                requestOptions: RequestOptions(path: ''),
                data: {
                  'success': true,
                  'data': {
                    'dda_license_no': 'DDA-100',
                    'pharmacist_in_charge_name': 'Ram',
                    'updated_at': '2026-05-15T10:00:00Z',
                  },
                  'meta': {},
                  'errors': [],
                },
                statusCode: 200,
              ));

      final result = await repo.fetch();

      expect(result, isNotNull);
      expect(result!.ddaLicenseNo, 'DDA-100');
    });

    test('upsert sends PATCH with body and returns model', () async {
      when(() => dio.patch<Map<String, dynamic>>(
            '/api/v1/me/pharmacy-dda',
            data: any(named: 'data'),
          )).thenAnswer((_) async => Response<Map<String, dynamic>>(
                requestOptions: RequestOptions(path: ''),
                data: {
                  'success': true,
                  'data': {
                    'dda_license_no': 'DDA-NEW',
                    'pharmacist_in_charge_name': 'New',
                    'updated_at': '2026-05-15T11:00:00Z',
                  },
                  'meta': {},
                  'errors': [],
                },
                statusCode: 200,
              ));

      final result = await repo.upsert(
        ddaLicenseNo: 'DDA-NEW',
        pharmacistInChargeName: 'New',
      );

      expect(result.ddaLicenseNo, 'DDA-NEW');
      verify(() => dio.patch<Map<String, dynamic>>(
            '/api/v1/me/pharmacy-dda',
            data: {
              'dda_license_no': 'DDA-NEW',
              'pharmacist_in_charge_name': 'New',
            },
          )).called(1);
    });

    test('upsert throws ValidationException on 422', () async {
      when(() => dio.patch<Map<String, dynamic>>(
            '/api/v1/me/pharmacy-dda',
            data: any(named: 'data'),
          )).thenThrow(DioException(
            requestOptions: RequestOptions(path: ''),
            response: Response<Map<String, dynamic>>(
              requestOptions: RequestOptions(path: ''),
              statusCode: 422,
              data: {
                'success': false,
                'errors': [
                  {'field': 'dda_license_no', 'message': 'Required.'}
                ],
              },
            ),
          ));

      expect(
        () => repo.upsert(ddaLicenseNo: ''),
        throwsA(isA<PharmacyDdaValidationException>()),
      );
    });
  });
}
```

- [ ] **Step 3: Run failing test**

```bash
flutter test test/features/pharmacy_dda/data/repositories/pharmacy_dda_repository_test.dart
```

Expected: build errors — `Target of URI doesn't exist`.

- [ ] **Step 4: Create the repository**

Create `lib/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:dio/dio.dart';

abstract class PharmacyDdaRepository {
  Future<PharmacyDdaInfo?> fetch();
  Future<PharmacyDdaInfo> upsert({
    required String ddaLicenseNo,
    String? pharmacistInChargeName,
  });
}

class PharmacyDdaValidationException implements Exception {
  PharmacyDdaValidationException(this.errors);
  final List<Map<String, dynamic>> errors;

  String? messageFor(String field) {
    for (final e in errors) {
      if (e['field'] == field) return e['message'] as String?;
    }
    return null;
  }
}

class HttpPharmacyDdaRepository implements PharmacyDdaRepository {
  HttpPharmacyDdaRepository({required Dio dio}) : _dio = dio;

  final Dio _dio;

  @override
  Future<PharmacyDdaInfo?> fetch() async {
    final response = await _dio.get<Map<String, dynamic>>('/api/v1/me/pharmacy-dda');
    final data = response.data?['data'];
    if (data is! Map<String, dynamic>) return null;
    return PharmacyDdaInfo.fromJson(data);
  }

  @override
  Future<PharmacyDdaInfo> upsert({
    required String ddaLicenseNo,
    String? pharmacistInChargeName,
  }) async {
    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        '/api/v1/me/pharmacy-dda',
        data: {
          'dda_license_no': ddaLicenseNo,
          'pharmacist_in_charge_name': pharmacistInChargeName,
        },
      );
      final data = response.data?['data'] as Map<String, dynamic>;
      return PharmacyDdaInfo.fromJson(data);
    } on DioException catch (e) {
      if (e.response?.statusCode == 422) {
        final errors = (e.response?.data?['errors'] as List?)
                ?.cast<Map<String, dynamic>>() ??
            const [];
        throw PharmacyDdaValidationException(errors);
      }
      rethrow;
    }
  }
}
```

- [ ] **Step 5: Run tests, verify pass**

```bash
flutter test test/features/pharmacy_dda/data/repositories/pharmacy_dda_repository_test.dart
```

Expected: 4 passing.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart \
  test/features/pharmacy_dda/data/repositories/pharmacy_dda_repository_test.dart
git commit -m "feat(pharmacy-dda): mobile repository with envelope/422 handling

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M3: Cubit + state (TDD with bloc_test)

**Files:**
- Create: `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart`
- Create: `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart`
- Create: `test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart`

- [ ] **Step 1: Write failing tests**

Create `test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart';
import 'package:app/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart';
import 'package:bloc_test/bloc_test.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';

class _MockRepo extends Mock implements PharmacyDdaRepository {}

void main() {
  late _MockRepo repo;

  setUp(() {
    repo = _MockRepo();
  });

  blocTest<PharmacyDdaCubit, PharmacyDdaState>(
    'load emits loading -> loaded(null) when API returns null',
    build: () {
      when(() => repo.fetch()).thenAnswer((_) async => null);
      return PharmacyDdaCubit(repository: repo);
    },
    act: (c) => c.load(),
    expect: () => [
      const PharmacyDdaState.loading(),
      const PharmacyDdaState.loaded(info: null),
    ],
  );

  blocTest<PharmacyDdaCubit, PharmacyDdaState>(
    'load emits loading -> loaded(info) when API returns a record',
    build: () {
      when(() => repo.fetch()).thenAnswer((_) async =>
          const PharmacyDdaInfo(ddaLicenseNo: 'DDA-1', pharmacistInChargeName: 'R'));
      return PharmacyDdaCubit(repository: repo);
    },
    act: (c) => c.load(),
    expect: () => [
      const PharmacyDdaState.loading(),
      const PharmacyDdaState.loaded(
        info: PharmacyDdaInfo(ddaLicenseNo: 'DDA-1', pharmacistInChargeName: 'R'),
      ),
    ],
  );

  blocTest<PharmacyDdaCubit, PharmacyDdaState>(
    'load emits error on failure',
    build: () {
      when(() => repo.fetch()).thenThrow(Exception('boom'));
      return PharmacyDdaCubit(repository: repo);
    },
    act: (c) => c.load(),
    expect: () => [
      const PharmacyDdaState.loading(),
      const PharmacyDdaState.error(message: 'Exception: boom'),
    ],
  );

  blocTest<PharmacyDdaCubit, PharmacyDdaState>(
    'save emits saving -> saved on success',
    build: () {
      when(() => repo.upsert(
            ddaLicenseNo: 'DDA-2',
            pharmacistInChargeName: 'New',
          )).thenAnswer((_) async =>
          const PharmacyDdaInfo(ddaLicenseNo: 'DDA-2', pharmacistInChargeName: 'New'));
      return PharmacyDdaCubit(repository: repo);
    },
    act: (c) => c.save(ddaLicenseNo: 'DDA-2', pharmacistInChargeName: 'New'),
    expect: () => [
      const PharmacyDdaState.saving(),
      const PharmacyDdaState.saved(
        info: PharmacyDdaInfo(ddaLicenseNo: 'DDA-2', pharmacistInChargeName: 'New'),
      ),
    ],
  );

  blocTest<PharmacyDdaCubit, PharmacyDdaState>(
    'save emits saving -> validationError on 422',
    build: () {
      when(() => repo.upsert(
            ddaLicenseNo: any(named: 'ddaLicenseNo'),
            pharmacistInChargeName: any(named: 'pharmacistInChargeName'),
          )).thenThrow(PharmacyDdaValidationException([
        {'field': 'dda_license_no', 'message': 'Required.'}
      ]));
      return PharmacyDdaCubit(repository: repo);
    },
    act: (c) => c.save(ddaLicenseNo: '', pharmacistInChargeName: null),
    expect: () => [
      const PharmacyDdaState.saving(),
      isA<PharmacyDdaState>().having((s) => s.status, 'status',
          PharmacyDdaStatus.validationError),
    ],
  );
}
```

- [ ] **Step 2: Run failing test**

```bash
flutter test test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart
```

Expected: build errors.

- [ ] **Step 3: Create state**

Create `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:equatable/equatable.dart';

enum PharmacyDdaStatus { initial, loading, loaded, saving, saved, error, validationError }

class PharmacyDdaState extends Equatable {
  const PharmacyDdaState({
    required this.status,
    this.info,
    this.message,
    this.fieldErrors = const {},
  });

  const PharmacyDdaState.initial() : this(status: PharmacyDdaStatus.initial);
  const PharmacyDdaState.loading() : this(status: PharmacyDdaStatus.loading);
  const PharmacyDdaState.loaded({PharmacyDdaInfo? info})
      : this(status: PharmacyDdaStatus.loaded, info: info);
  const PharmacyDdaState.saving() : this(status: PharmacyDdaStatus.saving);
  const PharmacyDdaState.saved({required PharmacyDdaInfo info})
      : this(status: PharmacyDdaStatus.saved, info: info);
  const PharmacyDdaState.error({required String message})
      : this(status: PharmacyDdaStatus.error, message: message);
  const PharmacyDdaState.validationError({required Map<String, String> fieldErrors})
      : this(status: PharmacyDdaStatus.validationError, fieldErrors: fieldErrors);

  final PharmacyDdaStatus status;
  final PharmacyDdaInfo? info;
  final String? message;
  final Map<String, String> fieldErrors;

  @override
  List<Object?> get props => [status, info, message, fieldErrors];
}
```

- [ ] **Step 4: Create cubit**

Create `lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

class PharmacyDdaCubit extends Cubit<PharmacyDdaState> {
  PharmacyDdaCubit({required PharmacyDdaRepository repository})
      : _repository = repository,
        super(const PharmacyDdaState.initial());

  final PharmacyDdaRepository _repository;

  Future<void> load() async {
    emit(const PharmacyDdaState.loading());
    try {
      final info = await _repository.fetch();
      emit(PharmacyDdaState.loaded(info: info));
    } on Object catch (e) {
      emit(PharmacyDdaState.error(message: e.toString()));
    }
  }

  Future<void> save({
    required String ddaLicenseNo,
    String? pharmacistInChargeName,
  }) async {
    emit(const PharmacyDdaState.saving());
    try {
      final info = await _repository.upsert(
        ddaLicenseNo: ddaLicenseNo,
        pharmacistInChargeName: pharmacistInChargeName,
      );
      emit(PharmacyDdaState.saved(info: info));
    } on PharmacyDdaValidationException catch (e) {
      final fieldErrors = <String, String>{
        for (final err in e.errors)
          (err['field'] as String? ?? ''): err['message'] as String? ?? '',
      }..removeWhere((k, _) => k.isEmpty);
      emit(PharmacyDdaState.validationError(fieldErrors: fieldErrors));
    } on Object catch (e) {
      emit(PharmacyDdaState.error(message: e.toString()));
    }
  }
}
```

- [ ] **Step 5: Run, verify pass**

```bash
flutter test test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart
```

Expected: 5 passing.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart \
  lib/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart \
  test/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit_test.dart
git commit -m "feat(pharmacy-dda): mobile cubit (load/save/validation)

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M4: Localization keys

**Files:**
- Modify: `lib/l10n/app_en.arb`
- Modify: `lib/l10n/app_ne.arb`

- [ ] **Step 1: Inspect existing ARB format**

```bash
head -30 lib/l10n/app_en.arb 2>/dev/null
```

(Confirm whether keys are camelCase or snake_case, whether `@key` descriptors are required. Match exactly.)

- [ ] **Step 2: Add keys to `app_en.arb`** (insert before the closing `}`):

```json
  "pharmacyDdaTileTitleEmpty": "Add pharmacy DDA license",
  "pharmacyDdaTileTitleFilled": "Pharmacy DDA license",
  "pharmacyDdaTileSubtitleRequired": "Required for ADR reporting",
  "pharmacyDdaTileSubtitleEdit": "Tap to edit",
  "pharmacyDdaPageTitle": "Pharmacy DDA info",
  "pharmacyDdaFieldLicense": "DDA license number",
  "pharmacyDdaFieldPharmacistName": "Pharmacist in charge — name",
  "pharmacyDdaSaveCta": "Save",
  "pharmacyDdaSavedToast": "DDA info saved.",
  "pharmacyDdaErrorLoad": "Could not load your DDA info.",
  "pharmacyDdaErrorSave": "Could not save. Please try again.",
  "adrBlockerDdaLicenseCta": "Add DDA license",
  "adrBlockerDdaLicenseHint": "Add your pharmacy's DDA license number to start filing reports."
```

- [ ] **Step 3: Add Nepali translations to `app_ne.arb`** (matching keys):

```json
  "pharmacyDdaTileTitleEmpty": "फार्मेसी DDA लाइसेन्स थप्नुहोस्",
  "pharmacyDdaTileTitleFilled": "फार्मेसी DDA लाइसेन्स",
  "pharmacyDdaTileSubtitleRequired": "ADR रिपोर्टिङका लागि आवश्यक",
  "pharmacyDdaTileSubtitleEdit": "सम्पादन गर्न ट्याप गर्नुहोस्",
  "pharmacyDdaPageTitle": "फार्मेसी DDA जानकारी",
  "pharmacyDdaFieldLicense": "DDA लाइसेन्स नम्बर",
  "pharmacyDdaFieldPharmacistName": "इन्चार्ज फार्मासिस्ट — नाम",
  "pharmacyDdaSaveCta": "बचत गर्नुहोस्",
  "pharmacyDdaSavedToast": "DDA जानकारी बचत भयो।",
  "pharmacyDdaErrorLoad": "तपाईंको DDA जानकारी लोड गर्न सकिएन।",
  "pharmacyDdaErrorSave": "बचत गर्न सकिएन। कृपया फेरि प्रयास गर्नुहोस्।",
  "adrBlockerDdaLicenseCta": "DDA लाइसेन्स थप्नुहोस्",
  "adrBlockerDdaLicenseHint": "ADR रिपोर्ट दर्ता गर्न सुरु गर्न तपाईंको फार्मेसीको DDA लाइसेन्स नम्बर थप्नुहोस्।"
```

- [ ] **Step 4: Generate localizations**

```bash
flutter gen-l10n
```

Expected: no errors. New methods like `AppLocalizations.of(context).pharmacyDdaPageTitle` available.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add lib/l10n/app_en.arb lib/l10n/app_ne.arb
# Generated files (only if l10n.yaml writes them into source control)
git status lib/l10n/ 2>/dev/null | grep -E "app_localizations.*dart$" | awk '{print $2}' | xargs -r git add
git commit -m "i18n(pharmacy-dda): en+ne strings for tile, page, blocker CTA

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M5: `PharmacyDdaPage` (widget + form)

**Files:**
- Create: `lib/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart`
- Create: `test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart`

- [ ] **Step 1: Write failing widget test**

Create `test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/models/pharmacy_dda_info.dart';
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:app/l10n/generated/app_localizations.dart';

class _MockRepo extends Mock implements PharmacyDdaRepository {}

void main() {
  late _MockRepo repo;

  setUp(() {
    repo = _MockRepo();
  });

  Widget _wrap(Widget child) => MaterialApp(
        localizationsDelegates: const [
          AppLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        supportedLocales: AppLocalizations.supportedLocales,
        home: child,
      );

  testWidgets('shows empty form when API returns null', (tester) async {
    when(() => repo.fetch()).thenAnswer((_) async => null);

    await tester.pumpWidget(_wrap(PharmacyDdaPage(repository: repo)));
    await tester.pumpAndSettle();

    expect(find.byType(TextFormField), findsNWidgets(2));
    expect(find.text('Save'), findsOneWidget);
  });

  testWidgets('prefills fields when API returns a record', (tester) async {
    when(() => repo.fetch()).thenAnswer((_) async =>
        const PharmacyDdaInfo(ddaLicenseNo: 'DDA-PRE', pharmacistInChargeName: 'PreName'));

    await tester.pumpWidget(_wrap(PharmacyDdaPage(repository: repo)));
    await tester.pumpAndSettle();

    expect(find.text('DDA-PRE'), findsOneWidget);
    expect(find.text('PreName'), findsOneWidget);
  });

  testWidgets('submits on save tap and pops with true', (tester) async {
    when(() => repo.fetch()).thenAnswer((_) async => null);
    when(() => repo.upsert(
          ddaLicenseNo: 'DDA-X',
          pharmacistInChargeName: 'NameX',
        )).thenAnswer((_) async =>
        const PharmacyDdaInfo(ddaLicenseNo: 'DDA-X', pharmacistInChargeName: 'NameX'));

    bool? popResult;
    await tester.pumpWidget(_wrap(Builder(builder: (ctx) {
      return Scaffold(
        body: Center(
          child: ElevatedButton(
            child: const Text('go'),
            onPressed: () async {
              popResult = await Navigator.of(ctx).push<bool>(
                MaterialPageRoute(builder: (_) => PharmacyDdaPage(repository: repo)),
              );
            },
          ),
        ),
      );
    })));
    await tester.tap(find.text('go'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextFormField).at(0), 'DDA-X');
    await tester.enterText(find.byType(TextFormField).at(1), 'NameX');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();

    expect(popResult, isTrue);
  });

  testWidgets('shows field error on validation failure', (tester) async {
    when(() => repo.fetch()).thenAnswer((_) async => null);
    when(() => repo.upsert(
          ddaLicenseNo: any(named: 'ddaLicenseNo'),
          pharmacistInChargeName: any(named: 'pharmacistInChargeName'),
        )).thenThrow(PharmacyDdaValidationException([
      {'field': 'dda_license_no', 'message': 'Required.'}
    ]));

    await tester.pumpWidget(_wrap(PharmacyDdaPage(repository: repo)));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();

    expect(find.text('Required.'), findsOneWidget);
  });
}
```

- [ ] **Step 2: Run failing test**

```bash
flutter test test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart
```

Expected: build error — `PharmacyDdaPage` undefined.

- [ ] **Step 3: Create the page**

Create `lib/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/bloc/pharmacy_dda_cubit.dart';
import 'package:app/features/pharmacy_dda/presentation/bloc/pharmacy_dda_state.dart';
import 'package:app/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

class PharmacyDdaPage extends StatelessWidget {
  const PharmacyDdaPage({super.key, required this.repository});

  final PharmacyDdaRepository repository;

  static Route<bool> route({required PharmacyDdaRepository repository}) =>
      MaterialPageRoute<bool>(builder: (_) => PharmacyDdaPage(repository: repository));

  @override
  Widget build(BuildContext context) {
    return BlocProvider<PharmacyDdaCubit>(
      create: (_) => PharmacyDdaCubit(repository: repository)..load(),
      child: const _PharmacyDdaView(),
    );
  }
}

class _PharmacyDdaView extends StatefulWidget {
  const _PharmacyDdaView();

  @override
  State<_PharmacyDdaView> createState() => _PharmacyDdaViewState();
}

class _PharmacyDdaViewState extends State<_PharmacyDdaView> {
  final _formKey = GlobalKey<FormState>();
  final _licenseController = TextEditingController();
  final _pharmacistController = TextEditingController();
  bool _hydrated = false;

  @override
  void dispose() {
    _licenseController.dispose();
    _pharmacistController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context)!;

    return BlocConsumer<PharmacyDdaCubit, PharmacyDdaState>(
      listener: (context, state) {
        if (state.status == PharmacyDdaStatus.loaded && !_hydrated) {
          _hydrated = true;
          _licenseController.text = state.info?.ddaLicenseNo ?? '';
          _pharmacistController.text = state.info?.pharmacistInChargeName ?? '';
        }
        if (state.status == PharmacyDdaStatus.saved) {
          ScaffoldMessenger.of(context)
            ..hideCurrentSnackBar()
            ..showSnackBar(SnackBar(content: Text(t.pharmacyDdaSavedToast)));
          Navigator.of(context).pop(true);
        }
        if (state.status == PharmacyDdaStatus.error) {
          ScaffoldMessenger.of(context)
            ..hideCurrentSnackBar()
            ..showSnackBar(SnackBar(content: Text(state.message ?? t.pharmacyDdaErrorSave)));
        }
      },
      builder: (context, state) {
        final isBusy = state.status == PharmacyDdaStatus.loading ||
            state.status == PharmacyDdaStatus.saving;

        return Scaffold(
          appBar: AppBar(title: Text(t.pharmacyDdaPageTitle)),
          body: SafeArea(
            child: state.status == PharmacyDdaStatus.loading && !_hydrated
                ? const Center(child: CircularProgressIndicator())
                : Padding(
                    padding: const EdgeInsets.all(20),
                    child: Form(
                      key: _formKey,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          TextFormField(
                            controller: _licenseController,
                            maxLength: 64,
                            decoration: InputDecoration(
                              labelText: t.pharmacyDdaFieldLicense,
                              errorText: state.fieldErrors['dda_license_no'],
                            ),
                            validator: (v) =>
                                (v == null || v.trim().isEmpty) ? t.pharmacyDdaErrorSave : null,
                          ),
                          const SizedBox(height: 16),
                          TextFormField(
                            controller: _pharmacistController,
                            maxLength: 255,
                            decoration: InputDecoration(
                              labelText: t.pharmacyDdaFieldPharmacistName,
                              errorText: state.fieldErrors['pharmacist_in_charge_name'],
                            ),
                          ),
                          const SizedBox(height: 24),
                          FilledButton(
                            onPressed: isBusy
                                ? null
                                : () {
                                    if (_formKey.currentState?.validate() != true) return;
                                    context.read<PharmacyDdaCubit>().save(
                                          ddaLicenseNo: _licenseController.text.trim(),
                                          pharmacistInChargeName:
                                              _pharmacistController.text.trim().isEmpty
                                                  ? null
                                                  : _pharmacistController.text.trim(),
                                        );
                                  },
                            child: Text(t.pharmacyDdaSaveCta),
                          ),
                        ],
                      ),
                    ),
                  ),
          ),
        );
      },
    );
  }
}
```

- [ ] **Step 4: Run tests, verify pass**

```bash
flutter test test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart
```

Expected: 4 passing.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart \
  test/features/pharmacy_dda/presentation/pages/pharmacy_dda_page_test.dart
git commit -m "feat(pharmacy-dda): mobile PharmacyDdaPage with load/save form

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M6: You-page entry tile

**Files:**
- Create: `lib/features/you/widgets/pharmacy_dda_entry_tile.dart`
- Create: `test/features/you/widgets/pharmacy_dda_entry_tile_test.dart`
- Modify: `lib/features/you/view/you_page.dart`

- [ ] **Step 1: Write failing widget test**

Create `test/features/you/widgets/pharmacy_dda_entry_tile_test.dart`:

```dart
import 'package:app/features/you/widgets/pharmacy_dda_entry_tile.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:app/l10n/generated/app_localizations.dart';

void main() {
  Widget _wrap(Widget child) => MaterialApp(
        localizationsDelegates: const [
          AppLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        supportedLocales: AppLocalizations.supportedLocales,
        home: Scaffold(body: child),
      );

  testWidgets('renders "Add" label when license absent', (tester) async {
    await tester.pumpWidget(_wrap(const PharmacyDdaEntryTile(
      ddaLicenseNo: null,
    )));
    await tester.pumpAndSettle();

    expect(find.text('Add pharmacy DDA license'), findsOneWidget);
    expect(find.text('Required for ADR reporting'), findsOneWidget);
  });

  testWidgets('renders license when present', (tester) async {
    await tester.pumpWidget(_wrap(const PharmacyDdaEntryTile(
      ddaLicenseNo: 'DDA-789',
    )));
    await tester.pumpAndSettle();

    expect(find.textContaining('DDA-789'), findsOneWidget);
    expect(find.text('Tap to edit'), findsOneWidget);
  });

  testWidgets('invokes onTap callback', (tester) async {
    bool tapped = false;
    await tester.pumpWidget(_wrap(PharmacyDdaEntryTile(
      ddaLicenseNo: null,
      onTap: () => tapped = true,
    )));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(PharmacyDdaEntryTile));
    expect(tapped, isTrue);
  });
}
```

- [ ] **Step 2: Run failing test**

```bash
flutter test test/features/you/widgets/pharmacy_dda_entry_tile_test.dart
```

Expected: build error.

- [ ] **Step 3: Create the tile**

Create `lib/features/you/widgets/pharmacy_dda_entry_tile.dart`:

```dart
import 'package:app/core/theme/app_colors.dart';
import 'package:app/l10n/generated/app_localizations.dart';
import 'package:flutter/material.dart';

class PharmacyDdaEntryTile extends StatelessWidget {
  const PharmacyDdaEntryTile({
    super.key,
    required this.ddaLicenseNo,
    this.onTap,
  });

  final String? ddaLicenseNo;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context)!;
    final hasLicense = (ddaLicenseNo ?? '').isNotEmpty;

    final title = hasLicense
        ? '${t.pharmacyDdaTileTitleFilled} · $ddaLicenseNo'
        : t.pharmacyDdaTileTitleEmpty;
    final subtitle = hasLicense
        ? t.pharmacyDdaTileSubtitleEdit
        : t.pharmacyDdaTileSubtitleRequired;

    return Material(
      color: AppColors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: AppColors.fewaBorderSoft),
          ),
          child: Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: hasLicense ? AppColors.fewaBlueSoft : Colors.orange.withOpacity(0.15),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(
                  Icons.medical_information_rounded,
                  color: hasLicense ? AppColors.fewaBlue : Colors.orange.shade800,
                  size: 22,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.fewaInk,
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Text(
                      subtitle,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: AppColors.fewaInk3,
                        fontSize: 12,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                  ],
                ),
              ),
              const Icon(
                Icons.chevron_right_rounded,
                color: AppColors.fewaInk4,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
```

- [ ] **Step 4: Wire the tile into the You page**

Open `lib/features/you/view/you_page.dart`. In the `_MemberProfileView.build()` `ListView` children (around line 245 — between `_BusinessesEntryTile` and the SizedBox/`YouSignOutButton`), add:

```dart
          const SizedBox(height: 12),
          const _PharmacyDdaEntryTileHost(),
```

Add the imports at the top of `you_page.dart`:

```dart
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart';
import 'package:app/features/you/widgets/pharmacy_dda_entry_tile.dart';
```

**Why the host widget owns the fetch:** the existing `Member` mobile model does not (yet) expose pharmacy_dda. Two ways to source the license number:

  (a) Quick & loosely-coupled — call `PharmacyDdaRepository.fetch()` from the tile host's own initState and store locally. One extra API call per You-page open but keeps `ProfileRepository` untouched.

  (b) Extend the existing `/api/v1/me/profile` response on the web (add `member.pharmacy_dda` block to the existing profile resource) and parse it in the mobile profile model.

  **Use (a) in this plan.** If you later want (b), open a separate follow-up task — do not bundle into this PR.

Add the host class near the bottom of `you_page.dart` (next to the other private widgets like `_BusinessesEntryTile`):

```dart
class _PharmacyDdaEntryTileHost extends StatefulWidget {
  const _PharmacyDdaEntryTileHost();
  @override
  State<_PharmacyDdaEntryTileHost> createState() => _PharmacyDdaEntryTileHostState();
}

class _PharmacyDdaEntryTileHostState extends State<_PharmacyDdaEntryTileHost> {
  String? _ddaLicenseNo;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final info = await context.read<PharmacyDdaRepository>().fetch();
      if (!mounted) return;
      setState(() {
        _ddaLicenseNo = info?.ddaLicenseNo;
        _loading = false;
      });
    } on Object {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const SizedBox(height: 64);
    }
    return PharmacyDdaEntryTile(
      ddaLicenseNo: _ddaLicenseNo,
      onTap: () async {
        final result = await Navigator.of(context).push<bool>(
          PharmacyDdaPage.route(repository: context.read<PharmacyDdaRepository>()),
        );
        if (result == true) await _load();
      },
    );
  }
}
```

- [ ] **Step 5: Register repository in app providers**

Find where other repositories are provided (likely `lib/app/app.dart` — search for `RepositoryProvider`). Add:

```dart
RepositoryProvider<PharmacyDdaRepository>(
  create: (ctx) => HttpPharmacyDdaRepository(dio: ctx.read<Dio>()),
),
```

(If the app uses a different DI pattern — e.g., `GetIt` — match that. Inspect `lib/app/app.dart` first.)

- [ ] **Step 6: Run tile test + flutter analyze**

```bash
flutter test test/features/you/widgets/pharmacy_dda_entry_tile_test.dart
flutter analyze
```

Expected: 3 widget tests passing; analyze clean.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/you/widgets/pharmacy_dda_entry_tile.dart \
  lib/features/you/view/you_page.dart \
  test/features/you/widgets/pharmacy_dda_entry_tile_test.dart \
  lib/app/app.dart
git commit -m "feat(pharmacy-dda): You-page entry tile + provider wiring

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M7: Update ADR blocker page CTA

**Files:**
- Modify: `lib/features/adr/presentation/pages/adr_eligibility_blocked_page.dart`
- Create or modify: `test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart`

- [ ] **Step 1: Write failing test**

Create or extend `test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart`:

```dart
import 'package:app/features/adr/presentation/pages/adr_eligibility_blocked_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:app/l10n/generated/app_localizations.dart';

void main() {
  Widget _wrap(Widget child) => MaterialApp(
        localizationsDelegates: const [
          AppLocalizations.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        supportedLocales: AppLocalizations.supportedLocales,
        home: child,
      );

  testWidgets('NO_DDA_LICENSE shows new self-serve CTA', (tester) async {
    await tester.pumpWidget(_wrap(const AdrEligibilityBlockedPage(
      reason: 'Pharmacy DDA license is required before submitting reports.',
      reasonCode: 'NO_DDA_LICENSE',
    )));
    await tester.pumpAndSettle();

    expect(find.text('Add DDA license'), findsOneWidget);
    expect(
      find.textContaining("Add your pharmacy's DDA license number"),
      findsOneWidget,
    );
    // The old "Contact NCDA admin..." copy is gone.
    expect(find.textContaining('Contact NCDA admin'), findsNothing);
  });

  testWidgets('NOT_A_MEMBER CTA is unchanged', (tester) async {
    await tester.pumpWidget(_wrap(const AdrEligibilityBlockedPage(
      reason: 'You are not yet a member.',
      reasonCode: 'NOT_A_MEMBER',
    )));
    await tester.pumpAndSettle();

    expect(find.text('Apply for Membership'), findsOneWidget);
  });
}
```

- [ ] **Step 2: Run failing test**

```bash
flutter test test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart
```

Expected: first test fails (current copy is `Contact NCDA admin…`, CTA is missing).

- [ ] **Step 3: Update the blocker page**

Open `lib/features/adr/presentation/pages/adr_eligibility_blocked_page.dart`.

**Update `_hintForCode`** (around line 30) — replace the `NO_DDA_LICENSE` branch:

```dart
      case 'NO_DDA_LICENSE':
        return AppLocalizations.of(context)?.adrBlockerDdaLicenseHint ??
            "Add your pharmacy's DDA license number to start filing reports.";
```

Since `_hintForCode` currently takes only `code`, change its signature to:

```dart
  String? _hintForCode(BuildContext context, String? code) {
```

and update the call site in `build()`:

```dart
    final hint = _hintForCode(context, reasonCode);
```

**Update `_primaryActionForCode`** to handle `NO_DDA_LICENSE`. Add a case before the `default:`:

```dart
      case 'NO_DDA_LICENSE':
        return (
          label: AppLocalizations.of(context)?.adrBlockerDdaLicenseCta ?? 'Add DDA license',
          icon: Icons.medical_information_rounded,
          onPressed: () async {
            final result = await Navigator.of(context).push<bool>(
              PharmacyDdaPage.route(repository: context.read<PharmacyDdaRepository>()),
            );
            if (result == true && context.mounted) {
              Navigator.of(context).pop();
            }
          },
        );
```

Add the necessary imports at the top:

```dart
import 'package:app/features/pharmacy_dda/data/repositories/pharmacy_dda_repository.dart';
import 'package:app/features/pharmacy_dda/presentation/pages/pharmacy_dda_page.dart';
import 'package:app/l10n/generated/app_localizations.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
```

- [ ] **Step 4: Run, verify pass**

```bash
flutter test test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart
```

Expected: 2 passing.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add \
  lib/features/adr/presentation/pages/adr_eligibility_blocked_page.dart \
  test/features/adr/presentation/pages/adr_eligibility_blocked_page_test.dart
git commit -m "feat(pharmacy-dda): ADR blocker deep-links to PharmacyDdaPage

NO_DDA_LICENSE now shows an 'Add DDA license' CTA that pushes the
self-serve page. On successful save, the blocker page pops and the
caller refreshes eligibility.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## Task M8: Full mobile test suite + push

- [ ] **Step 1: Run all tests and analyzer**

```bash
cd /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/fewaoms_clients_apps/ncda
flutter analyze
flutter test
```

Expected: analyze clean, all tests passing. (If pre-existing tests fail unrelated to this work, do NOT fix in this PR — note them.)

- [ ] **Step 2: Push**

```bash
[ "$(git branch --show-current)" = "feature/business-directory-admin-create" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git push -u origin feature/business-directory-admin-create
```

---

## Spec coverage check

| Spec requirement | Task covering it |
|------------------|------------------|
| `MemberPharmacyDdaService` single-writer | W1 |
| `GET /api/v1/me/pharmacy-dda` | W2 |
| `PATCH /api/v1/me/pharmacy-dda` | W2 |
| `UpdatePharmacyDdaRequest` | W2 |
| `PharmacyDdaResource` | W2 |
| Routes in `tenant-api.php` | W2 |
| `ApiEndpointDescriptionsSeeder` entries | W2 |
| Auto-unlock eligibility contract | W3 |
| Admin Livewire tab | W4 |
| Tenant admin design tokens | W4 partial |
| Phone column unchanged | W1 + W4 |
| Mobile branch creation | M0 |
| Mobile `PharmacyDdaInfo` model | M1 |
| Mobile repository + envelope/422 | M2 |
| Mobile cubit | M3 |
| Localization en+ne | M4 |
| Mobile `PharmacyDdaPage` | M5 |
| You-page tile + provider wiring | M6 |
| ADR blocker CTA | M7 |
| Mobile test suite green | M8 |

All spec sections mapped. No placeholder text in the plan body. No type/method renaming across tasks. No schema migration needed (column set already exists).

---

## Execution Handoff

**Plan complete and saved to `docs/superpowers/plans/2026-05-15-pharmacy-dda-self-serve.md`.**

Two execution options:

1. **Subagent-Driven (recommended)** — I dispatch a fresh subagent per task, review between tasks. Best when tasks have low coupling (which they do here — W1–W5 are sequential web, M0–M8 are sequential mobile; the web/mobile halves are independent and could be parallelized).

2. **Inline Execution** — Execute tasks in this session using executing-plans. Batch with checkpoints.

Which approach?
