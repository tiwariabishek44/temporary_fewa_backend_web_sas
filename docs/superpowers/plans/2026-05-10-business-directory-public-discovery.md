# Business Directory — Public Discovery & Member Submission Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the public-discovery surface (anonymous web + Flutter API) and the member-submit / admin-approve workflow for the Business Directory module, pivoting the schema to minimal fixed columns + dynamic field definitions.

**Architecture:** Existing partial implementation (4 tenant migrations + base service/Livewire from 2026-04-30) is extended with: a state-machine on `ListingService` (`pending|active|rejected|unlisted`), a one-listing-per-member uniqueness constraint, dropped legacy columns migrated into the existing `business_listing_field_definitions` EAV system, three new field types (`url`, `textarea`, `phone`), and three new surfaces (member self-service Livewire, public web pages, tenant REST API). Public visibility gated by tenant kill switch; module middleware gates all routes.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum (API), MySQL 8 (tenant DB), Tailwind 4, PHPUnit, stancl/tenancy v3.

**Spec reference:** `docs/superpowers/specs/2026-05-10-business-directory-public-discovery-design.md` (commit `252cc21`).

**Branch:** `feature/business-directory-public-discovery` (already created from `main`).

---

## Conventions

- **TDD red-green-refactor for every code task.** Test first; fail; implement; pass; commit.
- **Per-PR commits:** Each Phase produces one or more atomic commits. PRs at the end of each Phase.
- **Test environments:** Tenant tests use `tests/Feature/Tenancy/CreatesTenant.php` trait (already exists from prior work). API tests hit tenant subdomain via `Host` header per existing `tests/Feature/Api/V1/*` patterns.
- **Conventional commits:** `feat:`, `fix:`, `refactor:`, `test:`, `docs:`. Each commit ends with `Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>`.
- **API tester sync (CLAUDE.md non-negotiable):** Every `/api/v1/*` route added must get a matching entry in `database/seeders/ApiEndpointDescriptionsSeeder.php`. Run `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder` before committing API changes.

---

## File Structure

| Path | Role | Touched in Task |
|---|---|---|
| `database/migrations/tenant/2026_05_10_120000_extend_business_listings_for_moderation.php` | Status enum widen, audit fields, unique(user_id), drop legacy columns | T1 |
| `database/migrations/tenant/2026_05_10_120100_extend_business_listing_field_definitions_types.php` | Add `url`, `textarea`, `phone` to type enum | T2 |
| `database/migrations/tenant/2026_05_10_120200_extend_business_directory_audit_logs_actions.php` | Add `submitted`, `approved`, `rejected`, `member_edited`, `member_resubmitted` actions | T3 |
| `app/Models/BusinessListing.php` | New status constants, audit field casts, scope updates | T4 |
| `app/Models/BusinessListingFieldDefinition.php` | New type constants | T4 |
| `app/Models/BusinessDirectoryAuditLog.php` | New action constants | T4 |
| `app/Policies/BusinessListingPolicy.php` | NEW — authorize submit/edit/resubmit | T5 |
| `app/Providers/AuthServiceProvider.php` | Register policy | T5 |
| `app/Services/BusinessDirectory/ListingService.php` | State-machine methods (`submit`, `approve`, `reject`, `resubmit`, refactored `update`) | T5–T7 |
| `app/Support/BusinessDirectory/AutoApproveResolver.php` | NEW — reads `app_settings.business_directory.auto_approve` | T6 |
| `app/Services/BusinessDirectory/SeedDefaultFieldDefinitions.php` | NEW callable seeder for default fields | T8 |
| `app/Services/Modules/ModuleStateService.php` | Hook `SeedDefaultFieldDefinitions` into install path | T8 |
| `app/Livewire/Admin/BusinessDirectory/Index.php` | Extend with pending filter, rejected status, count badge | T11 |
| `app/Livewire/Admin/BusinessDirectory/Detail.php` | Status-aware action bar (approve/reject/unlist/relist) | T12 |
| `app/Livewire/Admin/BusinessDirectory/FieldsConfig.php` | Add new field types to picker | T13 |
| `app/Livewire/Admin/BusinessDirectory/Settings.php` | NEW — tenant settings page (gps, depth, auto_approve, public_enabled) | T14 |
| `resources/views/livewire/admin/business-directory/index.blade.php` | Pending filter UI, count badge | T11 |
| `resources/views/livewire/admin/business-directory/detail.blade.php` | Status-aware actions | T12 |
| `resources/views/livewire/admin/business-directory/settings.blade.php` | NEW | T14 |
| `app/Livewire/User/BusinessListing/Form.php` | NEW — member self-service | T15 |
| `resources/views/livewire/user/business-listing/form.blade.php` | NEW | T15 |
| `app/Livewire/Public/BusinessDirectory/Index.php` | NEW — public listing index | T18 |
| `app/Livewire/Public/BusinessDirectory/Detail.php` | NEW — public listing detail | T19 |
| `resources/views/livewire/public/business-directory/index.blade.php` | NEW | T18 |
| `resources/views/livewire/public/business-directory/detail.blade.php` | NEW | T19 |
| `app/Http/Controllers/Public/BusinessDirectorySitemapController.php` | NEW — sitemap.xml | T20 |
| `app/Http/Controllers/Api/V1/BusinessDirectory/PublicListingController.php` | NEW — `index`, `show` | T21 |
| `app/Http/Controllers/Api/V1/Me/BusinessListingController.php` | NEW — `show`, `store`, `update`, `formSchema` | T22 |
| `app/Http/Resources/Api/V1/BusinessListingResource.php` | NEW — list/detail resources | T23 |
| `app/Http/Resources/Api/V1/BusinessListingFormSchemaResource.php` | NEW — form schema response | T23 |
| `app/Http/Requests/Api/V1/Me/StoreBusinessListingRequest.php` | NEW | T22 |
| `app/Http/Requests/Api/V1/Me/UpdateBusinessListingRequest.php` | NEW | T22 |
| `app/Services/Notifications/BusinessDirectoryNotifier.php` | NEW — wraps NotificationDispatcher for module events | T27 |
| `lang/en/business_directory.php` | Bilingual strings (extend existing) | T27 |
| `lang/ne/business_directory.php` | Bilingual strings (extend existing) | T27 |
| `database/seeders/RolesAndPermissionsSeeder.php` | Add `business_directory.moderate`, `business_directory.settings.manage` | T11 |
| `database/seeders/ApiEndpointDescriptionsSeeder.php` | Descriptions for 6 new endpoints | T26 |
| `routes/tenant-web.php` | Public + member routes | T15, T18, T19, T20 |
| `routes/api.php` | API routes | T21, T22 |
| `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` | State machine unit tests | T5–T7 |
| `tests/Feature/Admin/BusinessDirectory/IndexTest.php` | Filter, count badge | T11 |
| `tests/Feature/Admin/BusinessDirectory/DetailTest.php` | Approve/reject/unlist/relist | T12 |
| `tests/Feature/Admin/BusinessDirectory/SettingsTest.php` | Settings persistence | T14 |
| `tests/Feature/User/BusinessListing/FormTest.php` | Submit/edit/resubmit | T16 |
| `tests/Feature/Public/BusinessDirectory/IndexTest.php` | Public browse | T18 |
| `tests/Feature/Public/BusinessDirectory/DetailTest.php` | Slug routing, 404 logic | T19 |
| `tests/Feature/Public/BusinessDirectory/SitemapTest.php` | Sitemap XML | T20 |
| `tests/Feature/Api/V1/BusinessDirectory/PublicListingsTest.php` | Public list API | T24 |
| `tests/Feature/Api/V1/BusinessDirectory/PublicListingDetailTest.php` | Public detail API | T24 |
| `tests/Feature/Api/V1/Me/BusinessListingTest.php` | Member API CRUD | T25 |
| `tests/Feature/Api/V1/Me/FormSchemaTest.php` | Form schema endpoint | T25 |
| `tests/Feature/Notifications/BusinessDirectoryNotifierTest.php` | Notification dispatch | T28 |

---

## PHASE 1 — Schema Foundation (Tasks 1–4)

End-state: tenant DB has the new columns / enum values; models expose constants. No behavioral changes. PR mergeable independently because no UI consumes the new fields yet.

### Task 1: Migration — extend `business_listings`

**Files:**
- Create: `database/migrations/tenant/2026_05_10_120000_extend_business_listings_for_moderation.php`

- [ ] **Step 1.1: Write the migration file**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop legacy columns first so we can rebuild status enum cleanly.
        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['unlisted_by']);
            $table->dropIndex('biz_listings_owner_idx');
        });

        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropColumn([
                'owner_name',
                'phone_secondary',
                'email',
                'details_en',
                'details_ne',
                'address_line',
                'banner_path',
                'profile_path',
            ]);
        });

        // Widen the status enum: pending | active | rejected | unlisted.
        DB::statement("ALTER TABLE business_listings MODIFY COLUMN status ENUM('pending','active','rejected','unlisted') NOT NULL DEFAULT 'pending'");

        Schema::table('business_listings', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')
                ->constrained('admin_users')->nullOnDelete();
            $table->text('reject_reason')->nullable()->after('rejected_by');

            $table->foreign('unlisted_by')->references('id')->on('admin_users')->nullOnDelete();

            $table->unique('user_id', 'biz_listings_user_unique');
            $table->index(['status', 'created_at'], 'biz_listings_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('business_listings', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropForeign(['unlisted_by']);
            $table->dropUnique('biz_listings_user_unique');
            $table->dropIndex('biz_listings_status_created_idx');
            $table->dropColumn([
                'submitted_at',
                'approved_at',
                'approved_by',
                'rejected_at',
                'rejected_by',
                'reject_reason',
            ]);
        });

        DB::statement("ALTER TABLE business_listings MODIFY COLUMN status ENUM('active','unlisted') NOT NULL DEFAULT 'active'");

        Schema::table('business_listings', function (Blueprint $table) {
            $table->string('owner_name', 120)->nullable();
            $table->string('phone_secondary', 32)->nullable();
            $table->string('email', 160)->nullable();
            $table->text('details_en')->nullable();
            $table->text('details_ne')->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('banner_path', 255)->nullable();
            $table->string('profile_path', 255)->nullable();

            $table->foreign('unlisted_by')->references('id')->on('admin_users')->nullOnDelete();
            $table->index(['user_id', 'status'], 'biz_listings_owner_idx');
        });
    }
};
```

- [ ] **Step 1.2: Run migration on test tenant DB**

```bash
php artisan tenant:migrate --fresh
```

Expected: migration runs cleanly. If existing tenant has the old `business_listings` table, it gets the schema changes.

- [ ] **Step 1.3: Commit**

```bash
git add database/migrations/tenant/2026_05_10_120000_extend_business_listings_for_moderation.php
git commit -m "$(cat <<'EOF'
feat(business-directory): widen status enum, drop legacy columns, add audit fields

Drops owner_name/phone_secondary/email/details/banner/profile/address from the
fixed columns (they become dynamic field definitions in T8). Widens status to
pending|active|rejected|unlisted and adds the per-state audit timestamps. Adds
unique(user_id) for one-listing-per-member.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

### Task 2: Migration — extend field definitions enum

**Files:**
- Create: `database/migrations/tenant/2026_05_10_120100_extend_business_listing_field_definitions_types.php`

- [ ] **Step 2.1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE business_listing_field_definitions MODIFY COLUMN type ENUM('text','email','number','select','image','url','textarea','phone') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE business_listing_field_definitions MODIFY COLUMN type ENUM('text','email','number','select','image') NOT NULL");
    }
};
```

- [ ] **Step 2.2: Run + commit**

```bash
php artisan tenant:migrate
git add database/migrations/tenant/2026_05_10_120100_extend_business_listing_field_definitions_types.php
git commit -m "feat(business-directory): add url/textarea/phone field types

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

### Task 3: Migration — extend audit log actions

**Files:**
- Create: `database/migrations/tenant/2026_05_10_120200_extend_business_directory_audit_logs_actions.php`

- [ ] **Step 3.1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE business_directory_audit_logs MODIFY COLUMN action ENUM('unlisted','relisted','submitted','approved','rejected','member_edited','member_resubmitted') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE business_directory_audit_logs MODIFY COLUMN action ENUM('unlisted','relisted') NOT NULL");
    }
};
```

- [ ] **Step 3.2: Run + commit**

```bash
php artisan tenant:migrate
git add database/migrations/tenant/2026_05_10_120200_extend_business_directory_audit_logs_actions.php
git commit -m "feat(business-directory): add submission/moderation actions to audit log

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

### Task 4: Update models with new constants

**Files:**
- Modify: `app/Models/BusinessListing.php`
- Modify: `app/Models/BusinessListingFieldDefinition.php`
- Modify: `app/Models/BusinessDirectoryAuditLog.php`

- [ ] **Step 4.1: Update `BusinessListing` constants and casts**

Edit `app/Models/BusinessListing.php`. Add status constants, audit field casts, and replace fillable list.

```php
public const STATUS_PENDING = 'pending';
public const STATUS_ACTIVE = 'active';
public const STATUS_REJECTED = 'rejected';
public const STATUS_UNLISTED = 'unlisted';

public const ALL_STATUSES = [
    self::STATUS_PENDING,
    self::STATUS_ACTIVE,
    self::STATUS_REJECTED,
    self::STATUS_UNLISTED,
];

protected $fillable = [
    'user_id',
    'business_name',
    'slug',
    'phone_primary',
    'province_id',
    'district_id',
    'local_level_id',
    'gps_lat',
    'gps_lng',
    'status',
    'submitted_at',
    'approved_at',
    'approved_by',
    'rejected_at',
    'rejected_by',
    'reject_reason',
    'unlisted_at',
    'unlisted_by',
    'unlist_reason',
];

protected function casts(): array
{
    return [
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'unlisted_at' => 'datetime',
        'gps_lat' => 'decimal:7',
        'gps_lng' => 'decimal:7',
    ];
}

public function approvedBy(): BelongsTo
{
    return $this->belongsTo(AdminUser::class, 'approved_by');
}

public function rejectedBy(): BelongsTo
{
    return $this->belongsTo(AdminUser::class, 'rejected_by');
}

public function isPending(): bool
{
    return $this->status === self::STATUS_PENDING;
}

public function isRejected(): bool
{
    return $this->status === self::STATUS_REJECTED;
}

public function isUnlisted(): bool
{
    return $this->status === self::STATUS_UNLISTED;
}

public function scopePending(Builder $query): Builder
{
    return $query->where('status', self::STATUS_PENDING);
}
```

Keep existing `isActive()`, `scopeActive()`, `unlistedBy()`, `user()`, `province()`, `district()`, `localLevel()`, `fieldValues()`, `auditLogs()`.

- [ ] **Step 4.2: Update `BusinessListingFieldDefinition` constants**

Edit `app/Models/BusinessListingFieldDefinition.php`. Add new type constants:

```php
public const TYPE_TEXT = 'text';
public const TYPE_EMAIL = 'email';
public const TYPE_NUMBER = 'number';
public const TYPE_SELECT = 'select';
public const TYPE_IMAGE = 'image';
public const TYPE_URL = 'url';
public const TYPE_TEXTAREA = 'textarea';
public const TYPE_PHONE = 'phone';

public const ALL_TYPES = [
    self::TYPE_TEXT,
    self::TYPE_EMAIL,
    self::TYPE_NUMBER,
    self::TYPE_SELECT,
    self::TYPE_IMAGE,
    self::TYPE_URL,
    self::TYPE_TEXTAREA,
    self::TYPE_PHONE,
];
```

- [ ] **Step 4.3: Update `BusinessDirectoryAuditLog` action constants**

Edit `app/Models/BusinessDirectoryAuditLog.php`:

```php
public const ACTION_SUBMITTED = 'submitted';
public const ACTION_APPROVED = 'approved';
public const ACTION_REJECTED = 'rejected';
public const ACTION_UNLISTED = 'unlisted';
public const ACTION_RELISTED = 'relisted';
public const ACTION_MEMBER_EDITED = 'member_edited';
public const ACTION_MEMBER_RESUBMITTED = 'member_resubmitted';
```

- [ ] **Step 4.4: Run existing tests**

```bash
php artisan test --filter=BusinessListing
```

Expected: existing tests still pass. If any test referenced dropped columns directly, update them (likely none — current tests are minimal).

- [ ] **Step 4.5: Commit**

```bash
git add app/Models/BusinessListing.php app/Models/BusinessListingFieldDefinition.php app/Models/BusinessDirectoryAuditLog.php
git commit -m "feat(business-directory): add status/type/action constants for new state machine

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## PHASE 2 — Service-Layer State Machine (Tasks 5–7)

End-state: `ListingService` exposes `submit`, `approve`, `reject`, `resubmit` methods; `update` auto-publishes for active listings; `BusinessListingPolicy` gates member actions; full unit test coverage.

### Task 5: Policy + AutoApproveResolver

**Files:**
- Create: `app/Policies/BusinessListingPolicy.php`
- Create: `app/Support/BusinessDirectory/AutoApproveResolver.php`
- Modify: `app/Providers/AuthServiceProvider.php`

- [ ] **Step 5.1: Write the policy**

```php
<?php

namespace App\Policies;

use App\Models\BusinessListing;
use App\Models\User;

class BusinessListingPolicy
{
    public function update(User $user, BusinessListing $listing): bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return in_array($listing->status, [
            BusinessListing::STATUS_PENDING,
            BusinessListing::STATUS_ACTIVE,
            BusinessListing::STATUS_REJECTED,
        ], true);
    }

    public function resubmit(User $user, BusinessListing $listing): bool
    {
        return $user->id === $listing->user_id
            && $listing->status === BusinessListing::STATUS_REJECTED;
    }

    public function delete(User $user, BusinessListing $listing): bool
    {
        return $user->id === $listing->user_id;
    }
}
```

- [ ] **Step 5.2: Register policy**

In `app/Providers/AuthServiceProvider.php` `$policies` array add:

```php
\App\Models\BusinessListing::class => \App\Policies\BusinessListingPolicy::class,
```

- [ ] **Step 5.3: Write `AutoApproveResolver`**

```php
<?php

namespace App\Support\BusinessDirectory;

use App\Models\AppSetting;

final class AutoApproveResolver
{
    public static function isEnabled(): bool
    {
        return (bool) AppSetting::getJsonPath('business_directory', 'auto_approve', false);
    }
}
```

If `AppSetting::getJsonPath` doesn't exist, use the existing pattern from `app/Support/Settings/` — read the `business_directory` row, decode JSON, return key. Inspect existing usage and mirror.

- [ ] **Step 5.4: Commit**

```bash
git add app/Policies/BusinessListingPolicy.php app/Providers/AuthServiceProvider.php app/Support/BusinessDirectory/AutoApproveResolver.php
git commit -m "feat(business-directory): add listing policy and auto-approve resolver

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

### Task 6: ListingService — `submit` and `approve` methods

**Files:**
- Modify: `app/Services/BusinessDirectory/ListingService.php`
- Create: `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`

- [ ] **Step 6.1: Write failing tests for `submit` and `approve`**

```php
<?php

namespace Tests\Unit\Services\BusinessDirectory;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\BusinessDirectoryAuditLog;
use App\Models\BusinessListing;
use App\Models\User;
use App\Services\BusinessDirectory\ListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ListingServiceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_submit_creates_listing_in_pending_status(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        $member = User::factory()->create();
        $service = app(ListingService::class);

        $listing = $service->submit($member, [
            'business_name' => 'Namaste Tours',
            'phone_primary' => '+9779812345678',
            'province_id' => 1,
            'district_id' => 1,
            'local_level_id' => 1,
        ], []);

        $this->assertSame(BusinessListing::STATUS_PENDING, $listing->status);
        $this->assertNotNull($listing->submitted_at);
        $this->assertNull($listing->approved_at);
        $this->assertDatabaseHas('business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => BusinessDirectoryAuditLog::ACTION_SUBMITTED,
        ]);
    }

    public function test_submit_skips_pending_when_auto_approve_enabled(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        AppSetting::setJsonPath('business_directory', 'auto_approve', true);

        $member = User::factory()->create();
        $listing = app(ListingService::class)->submit($member, $this->validAttrs(), []);

        $this->assertSame(BusinessListing::STATUS_ACTIVE, $listing->status);
        $this->assertNotNull($listing->approved_at);
        $this->assertNull($listing->approved_by);
    }

    public function test_approve_transitions_pending_to_active(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        $listing = BusinessListing::factory()->pending()->create();
        $admin = AdminUser::factory()->create();

        app(ListingService::class)->approve($listing, $admin);

        $this->assertSame(BusinessListing::STATUS_ACTIVE, $listing->fresh()->status);
        $this->assertSame($admin->id, $listing->fresh()->approved_by);
        $this->assertDatabaseHas('business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
            'actor_admin_id' => $admin->id,
        ]);
    }

    private function validAttrs(): array
    {
        return [
            'business_name' => 'Test',
            'phone_primary' => '+977000',
            'province_id' => 1,
            'district_id' => 1,
            'local_level_id' => 1,
        ];
    }
}
```

Run: `php artisan test tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`. Expected: FAIL — methods don't exist yet, factory missing.

- [ ] **Step 6.2: Add factory + factory states**

Create `database/factories/BusinessListingFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\BusinessListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class BusinessListingFactory extends Factory
{
    protected $model = BusinessListing::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'business_name' => $this->faker->company(),
            'slug' => $this->faker->slug(),
            'phone_primary' => '+977'.$this->faker->numerify('##########'),
            'province_id' => 1,
            'district_id' => 1,
            'local_level_id' => 1,
            'status' => BusinessListing::STATUS_ACTIVE,
            'submitted_at' => now(),
            'approved_at' => now(),
        ];
    }

    public function pending(): self
    {
        return $this->state([
            'status' => BusinessListing::STATUS_PENDING,
            'submitted_at' => now(),
            'approved_at' => null,
        ]);
    }

    public function rejected(): self
    {
        return $this->state([
            'status' => BusinessListing::STATUS_REJECTED,
            'rejected_at' => now(),
            'reject_reason' => 'Test reason',
        ]);
    }
}
```

- [ ] **Step 6.3: Implement `submit` method on `ListingService`**

Edit `app/Services/BusinessDirectory/ListingService.php`. Add:

```php
use App\Support\BusinessDirectory\AutoApproveResolver;

public function submit(
    User $member,
    array $attributes,
    array $fieldInputs = [],
    ?UploadedFile $banner = null,
    ?UploadedFile $profile = null,
): BusinessListing {
    return DB::transaction(function () use ($member, $attributes, $fieldInputs, $banner, $profile) {
        $autoApprove = AutoApproveResolver::isEnabled();

        $listing = BusinessListing::create([
            'user_id' => $member->id,
            'business_name' => $attributes['business_name'],
            'slug' => SlugGenerator::generate($attributes['business_name']),
            'phone_primary' => $attributes['phone_primary'],
            'province_id' => $attributes['province_id'] ?? null,
            'district_id' => $attributes['district_id'] ?? null,
            'local_level_id' => $attributes['local_level_id'] ?? null,
            'gps_lat' => $attributes['gps_lat'] ?? null,
            'gps_lng' => $attributes['gps_lng'] ?? null,
            'status' => $autoApprove ? BusinessListing::STATUS_ACTIVE : BusinessListing::STATUS_PENDING,
            'submitted_at' => now(),
            'approved_at' => $autoApprove ? now() : null,
        ]);

        if ($banner !== null) {
            $listing->update(['banner_path' => ListingImageStore::storeBanner($listing, $banner)]);
        }
        if ($profile !== null) {
            $listing->update(['profile_path' => ListingImageStore::storeProfile($listing, $profile)]);
        }

        $this->upsertFieldValues($listing, $fieldInputs);

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_user_id' => $member->id,
            'action' => BusinessDirectoryAuditLog::ACTION_SUBMITTED,
            'meta_json' => null,
            'created_at' => now(),
        ]);

        if ($autoApprove) {
            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => null,
                'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
                'meta_json' => ['auto' => true],
                'created_at' => now(),
            ]);
        }

        return $listing->fresh(['fieldValues.definition']);
    });
}
```

NOTE: `business_listings` removed `banner_path`/`profile_path` columns in T1 — they now live as field definitions. Update the above: drop the explicit banner/profile parameters; banner/profile arrive via `$fieldInputs` (image-typed field values). Re-read T1 schema and adjust `submit` accordingly:

```php
public function submit(
    User $member,
    array $attributes,
    array $fieldInputs = [],
): BusinessListing {
    return DB::transaction(function () use ($member, $attributes, $fieldInputs) {
        $autoApprove = AutoApproveResolver::isEnabled();

        $listing = BusinessListing::create([
            'user_id' => $member->id,
            'business_name' => $attributes['business_name'],
            'slug' => SlugGenerator::generate($attributes['business_name']),
            'phone_primary' => $attributes['phone_primary'],
            'province_id' => $attributes['province_id'] ?? null,
            'district_id' => $attributes['district_id'] ?? null,
            'local_level_id' => $attributes['local_level_id'] ?? null,
            'gps_lat' => $attributes['gps_lat'] ?? null,
            'gps_lng' => $attributes['gps_lng'] ?? null,
            'status' => $autoApprove ? BusinessListing::STATUS_ACTIVE : BusinessListing::STATUS_PENDING,
            'submitted_at' => now(),
            'approved_at' => $autoApprove ? now() : null,
        ]);

        $this->upsertFieldValues($listing, $fieldInputs);

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_user_id' => $member->id,
            'action' => BusinessDirectoryAuditLog::ACTION_SUBMITTED,
            'created_at' => now(),
        ]);

        if ($autoApprove) {
            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
                'meta_json' => ['auto' => true],
                'created_at' => now(),
            ]);
        }

        return $listing->fresh(['fieldValues.definition']);
    });
}
```

- [ ] **Step 6.4: Implement `approve` method**

```php
public function approve(BusinessListing $listing, AdminUser $admin): BusinessListing
{
    return DB::transaction(function () use ($listing, $admin) {
        $listing->update([
            'status' => BusinessListing::STATUS_ACTIVE,
            'approved_at' => now(),
            'approved_by' => $admin->id,
            'rejected_at' => null,
            'rejected_by' => null,
            'reject_reason' => null,
        ]);

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_admin_id' => $admin->id,
            'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
            'created_at' => now(),
        ]);

        // Notification dispatch deferred to T27 (BusinessDirectoryNotifier)
        // Per design: in-app + push to listing owner.

        return $listing->fresh();
    });
}
```

- [ ] **Step 6.5: Run tests, expect green**

```bash
php artisan test tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
```

Expected: 3 tests pass.

- [ ] **Step 6.6: Commit**

```bash
git add app/Services/BusinessDirectory/ListingService.php database/factories/BusinessListingFactory.php tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
git commit -m "feat(business-directory): submit and approve methods on ListingService

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

### Task 7: ListingService — `reject`, `resubmit`, refactor `update`

**Files:**
- Modify: `app/Services/BusinessDirectory/ListingService.php`
- Modify: `tests/Unit/Services/BusinessDirectory/ListingServiceTest.php`

- [ ] **Step 7.1: Write failing tests**

```php
public function test_reject_transitions_pending_to_rejected_with_reason(): void
{
    $tenant = $this->createTestTenant();
    tenancy()->initialize($tenant);

    $listing = BusinessListing::factory()->pending()->create();
    $admin = AdminUser::factory()->create();

    app(ListingService::class)->reject($listing, $admin, 'Incomplete information');

    $fresh = $listing->fresh();
    $this->assertSame(BusinessListing::STATUS_REJECTED, $fresh->status);
    $this->assertSame('Incomplete information', $fresh->reject_reason);
    $this->assertSame($admin->id, $fresh->rejected_by);
}

public function test_resubmit_flips_rejected_back_to_pending_clearing_reason(): void
{
    $tenant = $this->createTestTenant();
    tenancy()->initialize($tenant);

    $listing = BusinessListing::factory()->rejected()->create();

    app(ListingService::class)->resubmit($listing, ['business_name' => 'Updated Name'], []);

    $fresh = $listing->fresh();
    $this->assertSame(BusinessListing::STATUS_PENDING, $fresh->status);
    $this->assertSame('Updated Name', $fresh->business_name);
    $this->assertNull($fresh->reject_reason);
    $this->assertDatabaseHas('business_directory_audit_logs', [
        'listing_id' => $listing->id,
        'action' => 'member_resubmitted',
    ]);
}

public function test_update_on_active_listing_stays_active_audit_member_edited(): void
{
    $tenant = $this->createTestTenant();
    tenancy()->initialize($tenant);

    $listing = BusinessListing::factory()->create(); // active by default

    app(ListingService::class)->update($listing, ['business_name' => 'Edited']);

    $this->assertSame(BusinessListing::STATUS_ACTIVE, $listing->fresh()->status);
    $this->assertSame('Edited', $listing->fresh()->business_name);
    $this->assertDatabaseHas('business_directory_audit_logs', [
        'listing_id' => $listing->id,
        'action' => 'member_edited',
    ]);
}
```

Run, expect FAIL.

- [ ] **Step 7.2: Implement `reject`**

```php
public function reject(BusinessListing $listing, AdminUser $admin, string $reason): BusinessListing
{
    return DB::transaction(function () use ($listing, $admin, $reason) {
        $listing->update([
            'status' => BusinessListing::STATUS_REJECTED,
            'rejected_at' => now(),
            'rejected_by' => $admin->id,
            'reject_reason' => $reason,
        ]);

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_admin_id' => $admin->id,
            'action' => BusinessDirectoryAuditLog::ACTION_REJECTED,
            'meta_json' => ['reason' => $reason],
            'created_at' => now(),
        ]);

        return $listing->fresh();
    });
}
```

- [ ] **Step 7.3: Implement `resubmit`**

```php
public function resubmit(
    BusinessListing $listing,
    array $attributes,
    array $fieldInputs = [],
): BusinessListing {
    return DB::transaction(function () use ($listing, $attributes, $fieldInputs) {
        $autoApprove = AutoApproveResolver::isEnabled();

        if (isset($attributes['business_name']) && $attributes['business_name'] !== $listing->business_name) {
            $attributes['slug'] = SlugGenerator::generate($attributes['business_name'], $listing->id);
        }

        $attributes['status'] = $autoApprove ? BusinessListing::STATUS_ACTIVE : BusinessListing::STATUS_PENDING;
        $attributes['submitted_at'] = now();
        $attributes['rejected_at'] = null;
        $attributes['rejected_by'] = null;
        $attributes['reject_reason'] = null;

        if ($autoApprove) {
            $attributes['approved_at'] = now();
        }

        $listing->update($attributes);
        $this->upsertFieldValues($listing, $fieldInputs);

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_user_id' => $listing->user_id,
            'action' => BusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED,
            'created_at' => now(),
        ]);

        return $listing->fresh(['fieldValues.definition']);
    });
}
```

- [ ] **Step 7.4: Refactor `update` — auto-publish, audit `member_edited`**

Replace the existing `update` method:

```php
public function update(
    BusinessListing $listing,
    array $attributes,
    ?array $fieldInputs = null,
): BusinessListing {
    return DB::transaction(function () use ($listing, $attributes, $fieldInputs) {
        if (isset($attributes['business_name']) && $attributes['business_name'] !== $listing->business_name) {
            $attributes['slug'] = SlugGenerator::generate($attributes['business_name'], $listing->id);
        }

        $listing->update($attributes);

        if ($fieldInputs !== null) {
            $this->upsertFieldValues($listing, $fieldInputs);
        }

        BusinessDirectoryAuditLog::create([
            'listing_id' => $listing->id,
            'actor_user_id' => $listing->user_id,
            'action' => BusinessDirectoryAuditLog::ACTION_MEMBER_EDITED,
            'created_at' => now(),
        ]);

        return $listing->fresh(['fieldValues.definition']);
    });
}
```

- [ ] **Step 7.5: Run all service tests**

```bash
php artisan test tests/Unit/Services/BusinessDirectory/
```

Expected: all pass.

- [ ] **Step 7.6: Commit**

```bash
git add app/Services/BusinessDirectory/ListingService.php tests/Unit/Services/BusinessDirectory/ListingServiceTest.php
git commit -m "feat(business-directory): reject, resubmit, and refactor update for state machine

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## PHASE 3 — Default Field Definitions Seeder (Tasks 8–10)

End-state: `SeedDefaultFieldDefinitions` runs on module install; tenant gets the 14 default fields; admin can disable/edit/reorder.

### Task 8: SeedDefaultFieldDefinitions service

**Files:**
- Create: `app/Services/BusinessDirectory/SeedDefaultFieldDefinitions.php`
- Create: `tests/Unit/Services/BusinessDirectory/SeedDefaultFieldDefinitionsTest.php`

- [ ] **Step 8.1: Write failing test**

```php
<?php

namespace Tests\Unit\Services\BusinessDirectory;

use App\Models\BusinessListingFieldDefinition;
use App\Services\BusinessDirectory\SeedDefaultFieldDefinitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SeedDefaultFieldDefinitionsTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    public function test_seeds_14_default_definitions(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        app(SeedDefaultFieldDefinitions::class)->run();

        $this->assertSame(14, BusinessListingFieldDefinition::count());
        $this->assertDatabaseHas('business_listing_field_definitions', [
            'key' => 'owner_name',
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
            'required' => true,
        ]);
        $this->assertDatabaseHas('business_listing_field_definitions', [
            'key' => 'facebook',
            'type' => BusinessListingFieldDefinition::TYPE_URL,
        ]);
    }

    public function test_is_idempotent(): void
    {
        $tenant = $this->createTestTenant();
        tenancy()->initialize($tenant);

        app(SeedDefaultFieldDefinitions::class)->run();
        app(SeedDefaultFieldDefinitions::class)->run();

        $this->assertSame(14, BusinessListingFieldDefinition::count());
    }
}
```

- [ ] **Step 8.2: Implement service**

```php
<?php

namespace App\Services\BusinessDirectory;

use App\Models\BusinessListingFieldDefinition;

final class SeedDefaultFieldDefinitions
{
    public function run(): void
    {
        foreach ($this->definitions() as $row) {
            BusinessListingFieldDefinition::updateOrCreate(
                ['key' => $row['key']],
                $row,
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        $t = BusinessListingFieldDefinition::class;

        return [
            ['key' => 'owner_name',      'type' => $t::TYPE_TEXT,     'label_en' => 'Owner Name',          'label_ne' => 'मालिकको नाम',           'required' => true,  'sort_order' => 10,  'is_active' => true],
            ['key' => 'phone_secondary', 'type' => $t::TYPE_PHONE,    'label_en' => 'Secondary Phone',     'label_ne' => 'दोस्रो फोन',             'required' => false, 'sort_order' => 20,  'is_active' => true],
            ['key' => 'email',           'type' => $t::TYPE_EMAIL,    'label_en' => 'Email',               'label_ne' => 'इमेल',                  'required' => false, 'sort_order' => 30,  'is_active' => true],
            ['key' => 'banner_image',    'type' => $t::TYPE_IMAGE,    'label_en' => 'Banner Image',        'label_ne' => 'ब्यानर तस्बिर',         'required' => false, 'sort_order' => 40,  'is_active' => true],
            ['key' => 'profile_image',   'type' => $t::TYPE_IMAGE,    'label_en' => 'Profile Image',       'label_ne' => 'प्रोफाइल तस्बिर',       'required' => false, 'sort_order' => 50,  'is_active' => true],
            ['key' => 'details_en',      'type' => $t::TYPE_TEXTAREA, 'label_en' => 'Details (English)',   'label_ne' => 'विवरण (अंग्रेजी)',      'required' => false, 'sort_order' => 60,  'is_active' => true],
            ['key' => 'details_ne',      'type' => $t::TYPE_TEXTAREA, 'label_en' => 'Details (Nepali)',    'label_ne' => 'विवरण (नेपाली)',         'required' => false, 'sort_order' => 70,  'is_active' => true],
            ['key' => 'address_line',    'type' => $t::TYPE_TEXT,     'label_en' => 'Address',             'label_ne' => 'ठेगाना',                'required' => false, 'sort_order' => 80,  'is_active' => true],
            ['key' => 'website',         'type' => $t::TYPE_URL,      'label_en' => 'Website',             'label_ne' => 'वेबसाइट',                'required' => false, 'sort_order' => 90,  'is_active' => true],
            ['key' => 'facebook',        'type' => $t::TYPE_URL,      'label_en' => 'Facebook',            'label_ne' => 'फेसबुक',                'required' => false, 'sort_order' => 100, 'is_active' => true],
            ['key' => 'instagram',       'type' => $t::TYPE_URL,      'label_en' => 'Instagram',           'label_ne' => 'इन्स्टाग्राम',         'required' => false, 'sort_order' => 110, 'is_active' => true],
            ['key' => 'youtube',         'type' => $t::TYPE_URL,      'label_en' => 'YouTube',             'label_ne' => 'युट्युब',               'required' => false, 'sort_order' => 120, 'is_active' => true],
            ['key' => 'tiktok',          'type' => $t::TYPE_URL,      'label_en' => 'TikTok',              'label_ne' => 'टिकटक',                  'required' => false, 'sort_order' => 130, 'is_active' => true],
            ['key' => 'linkedin',        'type' => $t::TYPE_URL,      'label_en' => 'LinkedIn',            'label_ne' => 'लिंक्डइन',              'required' => false, 'sort_order' => 140, 'is_active' => true],
        ];
    }
}
```

- [ ] **Step 8.3: Run + commit**

```bash
php artisan test tests/Unit/Services/BusinessDirectory/SeedDefaultFieldDefinitionsTest.php
git add app/Services/BusinessDirectory/SeedDefaultFieldDefinitions.php tests/Unit/Services/BusinessDirectory/SeedDefaultFieldDefinitionsTest.php
git commit -m "feat(business-directory): seeder for 14 default field definitions

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

### Task 9: Hook seeder into ModuleStateService install path

**Files:**
- Modify: `app/Services/Modules/ModuleStateService.php`

- [ ] **Step 9.1: Locate install hook**

Read `app/Services/Modules/ModuleStateService.php`. The `setInstalled` method should have a post-install hook (existing module pattern). Add:

```php
if ($moduleKey === 'business_directory' && $installed) {
    app(\App\Services\BusinessDirectory\SeedDefaultFieldDefinitions::class)->run();
}
```

If the existing pattern uses an event or strategy, register a listener instead. Inspect existing code and follow it.

- [ ] **Step 9.2: Test (feature test for module install)**

Add to `tests/Feature/Modules/BusinessDirectoryInstallTest.php`:

```php
public function test_install_seeds_default_field_definitions(): void
{
    $tenant = $this->createTestTenant();
    tenancy()->initialize($tenant);

    app(\App\Services\Modules\ModuleStateService::class)
        ->setInstalled('business_directory', true);

    $this->assertSame(14, \App\Models\BusinessListingFieldDefinition::count());
}
```

- [ ] **Step 9.3: Commit**

### Task 10: Permissions seeder additions

**Files:**
- Modify: `database/seeders/RolesAndPermissionsSeeder.php`

- [ ] **Step 10.1: Add permissions**

In the `$permissions` array, append:

```php
['name' => 'business_directory.moderate',          'display_name' => 'Moderate business listings',     'group' => 'business_directory'],
['name' => 'business_directory.settings.manage',   'display_name' => 'Manage business directory settings', 'group' => 'business_directory'],
```

- [ ] **Step 10.2: Add to default-Admin and Moderator role assignments**

Find the role-permission grant block. Add `business_directory.moderate` to admin + moderator roles, `business_directory.settings.manage` to admin only.

- [ ] **Step 10.3: Run seeder + commit**

```bash
php artisan db:seed --class=RolesAndPermissionsSeeder
git add database/seeders/RolesAndPermissionsSeeder.php
git commit -m "feat(business-directory): add moderate + settings permissions

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
```

---

## PHASE 4 — Admin Moderation UI (Tasks 11–14)

End-state: admin can filter pending/active/rejected/unlisted; approve/reject with reason; manage settings; sidebar shows pending count.

### Task 11: Index — pending filter + count badge

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Index.php`
- Modify: `resources/views/livewire/admin/business-directory/index.blade.php`
- Create: `tests/Feature/Admin/BusinessDirectory/IndexTest.php`

- [ ] **Step 11.1: Update Index component**

Change `$statusFilter` default to `'pending'`. Update `render` to include `'all'`, `'pending'`, `'active'`, `'rejected'`, `'unlisted'` options. Pass a pending count to the view:

```php
public string $statusFilter = 'pending';

public function render(): View
{
    $query = BusinessListing::query()->with(['user:id,name,email', 'province', 'district', 'localLevel']);

    if ($this->statusFilter !== 'all') {
        $query->where('status', $this->statusFilter);
    }

    if ($this->search !== '') {
        $like = "%{$this->search}%";
        $query->where(function ($q) use ($like) {
            $q->where('business_name', 'like', $like)
                ->orWhere('phone_primary', 'like', $like);
        });
    }

    return view('livewire.admin.business-directory.index', [
        'listings' => $query->orderByDesc('submitted_at')->paginate(20),
        'pendingCount' => BusinessListing::pending()->count(),
    ])->layout('layouts.dashboard');
}
```

- [ ] **Step 11.2: Update blade view**

Add a status filter dropdown with 5 options. Add a pending-count badge near the title.

- [ ] **Step 11.3: Add test**

```php
public function test_pending_is_default_filter(): void
{
    $tenant = $this->createTestTenant();
    tenancy()->initialize($tenant);

    BusinessListing::factory()->count(2)->pending()->create();
    BusinessListing::factory()->count(3)->create(); // active

    $this->actingAs(AdminUser::factory()->withPermission('business_directory.view')->create(), 'admin');

    \Livewire\Livewire::test(\App\Livewire\Admin\BusinessDirectory\Index::class)
        ->assertSet('statusFilter', 'pending')
        ->assertViewHas('listings', fn ($l) => $l->total() === 2);
}
```

- [ ] **Step 11.4: Commit**

### Task 12: Detail — status-aware action bar

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/Detail.php`
- Modify: `resources/views/livewire/admin/business-directory/detail.blade.php`
- Create: `tests/Feature/Admin/BusinessDirectory/DetailTest.php`

- [ ] **Step 12.1: Add action methods**

```php
public string $rejectReason = '';
public string $unlistReason = '';

public function approve(): void
{
    $this->authorizeModerate();
    app(ListingService::class)->approve($this->listing, auth('admin')->user());
    session()->flash('status', __('business_directory.flash.approved'));
}

public function reject(): void
{
    $this->authorizeModerate();
    $this->validate(['rejectReason' => 'required|string|max:500']);
    app(ListingService::class)->reject($this->listing, auth('admin')->user(), $this->rejectReason);
    $this->rejectReason = '';
    session()->flash('status', __('business_directory.flash.rejected'));
}

public function unlist(): void
{
    $this->authorizeModerate();
    $this->validate(['unlistReason' => 'required|string|max:500']);
    app(ListingService::class)->unlist($this->listing, auth('admin')->user(), $this->unlistReason);
    $this->unlistReason = '';
    session()->flash('status', __('business_directory.flash.unlisted'));
}

public function relist(): void
{
    $this->authorizeModerate();
    app(ListingService::class)->relist($this->listing, auth('admin')->user());
    session()->flash('status', __('business_directory.flash.relisted'));
}

private function authorizeModerate(): void
{
    if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.moderate')) {
        abort(403);
    }
}
```

- [ ] **Step 12.2: Update view to render status-aware action bar**

In `detail.blade.php`, conditionally render buttons based on `$listing->status`. Show reject-reason textarea when `pending`. Show unlist-reason textarea when `active`.

- [ ] **Step 12.3: Update unlist link in `ListingService::unlist`**

Change `/you/my-business-listings` to `/you/my-business-listing` (singular) in the existing `unlist` method's notification dispatch.

- [ ] **Step 12.4: Tests**

Cover: approve transition, reject with reason, unlist with reason, relist, permission denied without `moderate`.

- [ ] **Step 12.5: Commit**

### Task 13: FieldsConfig — new field types

**Files:**
- Modify: `app/Livewire/Admin/BusinessDirectory/FieldsConfig.php`
- Modify: `resources/views/livewire/admin/business-directory/fields-config.blade.php`

- [ ] **Step 13.1: Add new types to picker**

In the type dropdown options, add:
- `url` → "URL"
- `textarea` → "Long Text"
- `phone` → "Phone Number"

- [ ] **Step 13.2: Add validation rules per type**

In `save()` method, validate URL fields with `url`, phone with regex (any non-empty string is fine for v1), textarea unconstrained.

- [ ] **Step 13.3: Reset-to-defaults action**

```php
public function resetToDefaults(): void
{
    if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.fields.manage')) {
        abort(403);
    }
    app(\App\Services\BusinessDirectory\SeedDefaultFieldDefinitions::class)->run();
    $this->refreshDefinitions();
}
```

- [ ] **Step 13.4: Commit**

### Task 14: Settings page

**Files:**
- Create: `app/Livewire/Admin/BusinessDirectory/Settings.php`
- Create: `resources/views/livewire/admin/business-directory/settings.blade.php`
- Modify: `routes/tenant-web.php`
- Create: `tests/Feature/Admin/BusinessDirectory/SettingsTest.php`

- [ ] **Step 14.1: Implement Settings component**

```php
<?php

namespace App\Livewire\Admin\BusinessDirectory;

use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Settings extends Component
{
    public bool $gpsEnabled = false;
    public string $locationDepth = 'district';
    public bool $autoApprove = false;
    public bool $publicEnabled = true;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.settings.manage')) {
            abort(403);
        }

        $settings = AppSetting::getJson('business_directory') ?? [];
        $this->gpsEnabled    = (bool) ($settings['gps_enabled']             ?? false);
        $this->locationDepth = (string) ($settings['location_required_depth'] ?? 'district');
        $this->autoApprove   = (bool) ($settings['auto_approve']            ?? false);
        $this->publicEnabled = (bool) ($settings['public_enabled']          ?? true);
    }

    public function save(): void
    {
        $this->validate([
            'locationDepth' => 'required|in:province,district,local_level',
        ]);

        AppSetting::setJson('business_directory', [
            'gps_enabled'             => $this->gpsEnabled,
            'location_required_depth' => $this->locationDepth,
            'auto_approve'            => $this->autoApprove,
            'public_enabled'          => $this->publicEnabled,
        ]);

        session()->flash('status', __('business_directory.flash.settings_saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.business-directory.settings')
            ->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 14.2: Blade view with form fields**

Toggle rows for `gpsEnabled`, `autoApprove`, `publicEnabled`; radio for `locationDepth` (province/district/local_level).

- [ ] **Step 14.3: Route**

In `routes/tenant-web.php` inside the `module:business_directory` group, add:

```php
Route::get('/admin/business-directory/settings', \App\Livewire\Admin\BusinessDirectory\Settings::class)
    ->middleware('admin.permission:business_directory.settings.manage')
    ->name('admin.business-directory.settings');
```

- [ ] **Step 14.4: Tests** — settings save, permission gate.

- [ ] **Step 14.5: Commit + open PR for Phase 4**

```bash
git push -u origin feature/business-directory-public-discovery
gh pr create --title "feat(business-directory): admin moderation UI + settings" --body "..."
```

---

## PHASE 5 — Member Self-Service (Tasks 15–17)

End-state: authenticated member can submit / view / edit / resubmit their listing at `/you/my-business-listing`.

### Task 15: User\BusinessListing\Form Livewire component

**Files:**
- Create: `app/Livewire/User/BusinessListing/Form.php`
- Create: `resources/views/livewire/user/business-listing/form.blade.php`
- Modify: `routes/tenant-web.php`

- [ ] **Step 15.1: Implement component**

```php
<?php

namespace App\Livewire\User\BusinessListing;

use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Services\BusinessDirectory\ListingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?BusinessListing $listing = null;
    public string $business_name = '';
    public string $phone_primary = '';
    public ?int $province_id = null;
    public ?int $district_id = null;
    public ?int $local_level_id = null;
    public ?string $gps_lat = null;
    public ?string $gps_lng = null;
    public array $fieldValues = []; // keyed by field_definition.id
    public array $fieldImages = []; // keyed by field_definition.id

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user, 401);

        $this->listing = BusinessListing::where('user_id', $user->id)->first();

        if ($this->listing) {
            $this->business_name = $this->listing->business_name;
            $this->phone_primary = $this->listing->phone_primary;
            $this->province_id = $this->listing->province_id;
            $this->district_id = $this->listing->district_id;
            $this->local_level_id = $this->listing->local_level_id;
            $this->gps_lat = $this->listing->gps_lat;
            $this->gps_lng = $this->listing->gps_lng;

            foreach ($this->listing->fieldValues as $fv) {
                $this->fieldValues[$fv->field_definition_id] = $fv->value_text ?? $fv->value_number;
            }
        }
    }

    public function submit(): void
    {
        $this->validateForm();

        $service = app(ListingService::class);
        $attrs = $this->fixedAttributes();
        $fieldInputs = $this->collectFieldInputs();

        $user = auth()->user();

        if ($this->listing === null) {
            $this->listing = $service->submit($user, $attrs, $fieldInputs);
            session()->flash('status', __('business_directory.flash.submitted'));
        } elseif ($this->listing->isRejected()) {
            $this->authorize('resubmit', $this->listing);
            $this->listing = $service->resubmit($this->listing, $attrs, $fieldInputs);
            session()->flash('status', __('business_directory.flash.resubmitted'));
        } else {
            $this->authorize('update', $this->listing);
            $this->listing = $service->update($this->listing, $attrs, $fieldInputs);
            session()->flash('status', __('business_directory.flash.updated'));
        }
    }

    private function validateForm(): void
    {
        $depth = \App\Models\AppSetting::getJsonPath('business_directory', 'location_required_depth', 'district');

        $rules = [
            'business_name' => 'required|string|max:160',
            'phone_primary' => 'required|string|max:32',
        ];
        if (in_array($depth, ['province', 'district', 'local_level'], true)) {
            $rules['province_id'] = 'required|integer|exists:provinces,id';
        }
        if (in_array($depth, ['district', 'local_level'], true)) {
            $rules['district_id'] = 'required|integer|exists:districts,id';
        }
        if ($depth === 'local_level') {
            $rules['local_level_id'] = 'required|integer|exists:local_levels,id';
        }

        if (\App\Models\AppSetting::getJsonPath('business_directory', 'gps_enabled', false)) {
            $rules['gps_lat'] = 'nullable|numeric|between:-90,90';
            $rules['gps_lng'] = 'nullable|numeric|between:-180,180';
        }

        $this->validate($rules);
    }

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

    private function collectFieldInputs(): array
    {
        $inputs = [];
        foreach (BusinessListingFieldDefinition::where('is_active', true)->get() as $def) {
            $entry = ['field_definition_id' => $def->id];

            if ($def->type === BusinessListingFieldDefinition::TYPE_NUMBER) {
                $entry['value_number'] = $this->fieldValues[$def->id] ?? null;
            } elseif ($def->type === BusinessListingFieldDefinition::TYPE_IMAGE) {
                if (isset($this->fieldImages[$def->id])) {
                    $entry['value_image'] = $this->fieldImages[$def->id];
                }
            } else {
                $entry['value_text'] = $this->fieldValues[$def->id] ?? null;
            }

            $inputs[] = $entry;
        }
        return $inputs;
    }

    public function render(): View
    {
        $defs = BusinessListingFieldDefinition::where('is_active', true)->orderBy('sort_order')->get();
        return view('livewire.user.business-listing.form', [
            'definitions' => $defs,
            'gpsEnabled' => \App\Models\AppSetting::getJsonPath('business_directory', 'gps_enabled', false),
            'locationDepth' => \App\Models\AppSetting::getJsonPath('business_directory', 'location_required_depth', 'district'),
        ])->layout('layouts.user');
    }
}
```

- [ ] **Step 15.2: Blade view** — render fixed fields + dynamic field loop with type-specific inputs. State banners for pending/rejected/unlisted.

- [ ] **Step 15.3: Route**

```php
Route::middleware(['auth', 'module:business_directory'])->group(function () {
    Route::get('/you/my-business-listing', \App\Livewire\User\BusinessListing\Form::class)
        ->name('user.business-listing.form');
});
```

### Task 16: User Form tests

**Files:**
- Create: `tests/Feature/User/BusinessListing/FormTest.php`

- [ ] **Step 16.1: Tests for submit, edit-while-active, resubmit-after-rejection, unlisted-readonly**

Cover all four state transitions with Livewire test calls.

### Task 17: Open Phase 5 PR

```bash
git push
gh pr create --title "feat(business-directory): member self-service listing form" --body "..."
```

---

## PHASE 6 — Public Discovery Web (Tasks 18–20)

End-state: anonymous users can browse `/businesses` and view `/businesses/{slug}`; sitemap.xml.

### Task 18: Public Index page

**Files:**
- Create: `app/Livewire/Public/BusinessDirectory/Index.php`
- Create: `resources/views/livewire/public/business-directory/index.blade.php`
- Create: `tests/Feature/Public/BusinessDirectory/IndexTest.php`

- [ ] **Step 18.1: Implement component**

```php
<?php

namespace App\Livewire\Public\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $province_id = null;
    public ?int $district_id = null;
    public ?int $local_level_id = null;

    protected $queryString = ['search', 'province_id', 'district_id', 'local_level_id'];

    public function mount(): void
    {
        if (! AppSetting::getJsonPath('business_directory', 'public_enabled', true)) {
            abort(404);
        }
    }

    public function render(): View
    {
        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel', 'fieldValues.definition']);

        if ($this->search !== '') {
            $query->where('business_name', 'like', "%{$this->search}%");
        }
        if ($this->province_id) {
            $query->where('province_id', $this->province_id);
        }
        if ($this->district_id) {
            $query->where('district_id', $this->district_id);
        }
        if ($this->local_level_id) {
            $query->where('local_level_id', $this->local_level_id);
        }

        return view('livewire.public.business-directory.index', [
            'listings' => $query->orderByDesc('approved_at')->paginate(20),
        ])->layout('layouts.public');
    }
}
```

- [ ] **Step 18.2: Blade view** — card grid, search box, location cascade.

- [ ] **Step 18.3: Route**

```php
Route::middleware('module:business_directory')->group(function () {
    Route::get('/businesses', \App\Livewire\Public\BusinessDirectory\Index::class)
        ->name('public.business-directory.index');
});
```

- [ ] **Step 18.4: Tests** — anonymous access, search, province/district filter, kill switch.

### Task 19: Public Detail page

**Files:**
- Create: `app/Livewire/Public/BusinessDirectory/Detail.php`
- Create: `resources/views/livewire/public/business-directory/detail.blade.php`
- Create: `tests/Feature/Public/BusinessDirectory/DetailTest.php`

- [ ] **Step 19.1: Implement** — slug-based lookup; 404 if not active or kill switch off; bilingual rendering.

```php
public function mount(string $slug): void
{
    if (! AppSetting::getJsonPath('business_directory', 'public_enabled', true)) {
        abort(404);
    }
    $this->listing = BusinessListing::where('slug', $slug)->active()->firstOrFail();
}
```

- [ ] **Step 19.2: View** — banner hero, profile, bilingual details, contact, social icons row.

- [ ] **Step 19.3: Tests** — slug, 404 logic, bilingual.

### Task 20: Sitemap controller

**Files:**
- Create: `app/Http/Controllers/Public/BusinessDirectorySitemapController.php`
- Create: `tests/Feature/Public/BusinessDirectory/SitemapTest.php`

- [ ] **Step 20.1: Controller**

```php
<?php

namespace App\Http\Controllers\Public;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class BusinessDirectorySitemapController extends Controller
{
    public function __invoke(): Response
    {
        if (! AppSetting::getJsonPath('business_directory', 'public_enabled', true)) {
            abort(404);
        }

        $listings = BusinessListing::active()->select(['slug', 'updated_at'])->get();

        $xml = view('public.business-directory.sitemap', compact('listings'))->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
```

- [ ] **Step 20.2: View `resources/views/public/business-directory/sitemap.blade.php`**

```php
<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($listings as $listing)
    <url>
        <loc>{{ route('public.business-directory.detail', $listing->slug) }}</loc>
        <lastmod>{{ $listing->updated_at->toAtomString() }}</lastmod>
    </url>
@endforeach
</urlset>
```

- [ ] **Step 20.3: Route + commit + Phase 6 PR**

---

## PHASE 7 — Tenant API Endpoints (Tasks 21–26)

End-state: 6 endpoints live, registered in API tester, fully tested.

### Task 21: Public listings API controller

**Files:**
- Create: `app/Http/Controllers/Api/V1/BusinessDirectory/PublicListingController.php`
- Create: `app/Http/Resources/Api/V1/BusinessListingResource.php`
- Create: `app/Http/Resources/Api/V1/BusinessListingDetailResource.php`

- [ ] **Step 21.1: List resource (summary)**

```php
<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class BusinessListingResource extends JsonResource
{
    public function toArray($request): array
    {
        $lang = $request->query('lang', 'en');

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'business_name' => $this->business_name,
            'phone_primary' => $this->phone_primary,
            'location' => [
                'province' => $this->whenLoaded('province', fn () => [
                    'id' => $this->province->id,
                    'name' => $this->province->{"name_{$lang}"} ?? $this->province->name_en,
                ]),
                'district' => $this->whenLoaded('district', fn () => [
                    'id' => $this->district->id,
                    'name' => $this->district->{"name_{$lang}"} ?? $this->district->name_en,
                ]),
                'local_level' => $this->whenLoaded('localLevel', fn () => [
                    'id' => $this->localLevel->id,
                    'name' => $this->localLevel->{"name_{$lang}"} ?? $this->localLevel->name_en,
                ]),
            ],
            'gps' => $this->gps_lat ? ['lat' => (float) $this->gps_lat, 'lng' => (float) $this->gps_lng] : null,
            'profile_image_url' => $this->profileImageUrl(),
            'banner_image_url' => $this->bannerImageUrl(),
        ];
    }
}
```

Add helper methods `profileImageUrl()` and `bannerImageUrl()` on `BusinessListing` model — read from `fieldValues` for keys `profile_image` and `banner_image` and return signed URLs.

- [ ] **Step 21.2: Detail resource**

Returns the same as list + a `fields` array of all active dynamic fields with locale-aware labels.

- [ ] **Step 21.3: Controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\BusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BusinessListingDetailResource;
use App\Http\Resources\Api\V1\BusinessListingResource;
use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $query = BusinessListing::active()->with(['province', 'district', 'localLevel']);

        if ($q = $request->query('q')) {
            $query->where('business_name', 'like', "%{$q}%");
        }
        foreach (['province_id', 'district_id', 'local_level_id'] as $key) {
            if ($v = $request->query($key)) {
                $query->where($key, $v);
            }
        }

        $sort = $request->query('sort', 'newest');
        $query = match ($sort) {
            'name_asc' => $query->orderBy('business_name'),
            default => $query->orderByDesc('approved_at'),
        };

        $listings = $query->cursorPaginate(20);

        return ApiResponse::ok(
            BusinessListingResource::collection($listings),
            ['next_cursor' => $listings->nextCursor()?->encode()],
        );
    }

    public function show(string $slug): JsonResponse
    {
        $this->ensurePublicEnabled();

        $listing = BusinessListing::active()
            ->where('slug', $slug)
            ->with(['province', 'district', 'localLevel', 'fieldValues.definition'])
            ->firstOrFail();

        return ApiResponse::ok(new BusinessListingDetailResource($listing));
    }

    private function ensurePublicEnabled(): void
    {
        if (! AppSetting::getJsonPath('business_directory', 'public_enabled', true)) {
            abort(404);
        }
    }
}
```

### Task 22: Member self-service API controller

**Files:**
- Create: `app/Http/Controllers/Api/V1/Me/BusinessListingController.php`
- Create: `app/Http/Requests/Api/V1/Me/StoreBusinessListingRequest.php`
- Create: `app/Http/Requests/Api/V1/Me/UpdateBusinessListingRequest.php`
- Create: `app/Http/Resources/Api/V1/MyBusinessListingResource.php`
- Create: `app/Http/Resources/Api/V1/BusinessListingFormSchemaResource.php`

- [ ] **Step 22.1: StoreBusinessListingRequest**

```php
public function rules(): array
{
    $depth = AppSetting::getJsonPath('business_directory', 'location_required_depth', 'district');
    $gps = AppSetting::getJsonPath('business_directory', 'gps_enabled', false);

    return array_merge([
        'business_name' => 'required|string|max:160',
        'phone_primary' => 'required|string|max:32',
        'province_id' => $depth !== null ? 'required|integer|exists:provinces,id' : 'nullable',
        'district_id' => in_array($depth, ['district', 'local_level']) ? 'required|integer|exists:districts,id' : 'nullable',
        'local_level_id' => $depth === 'local_level' ? 'required|integer|exists:local_levels,id' : 'nullable',
        'gps_lat' => $gps ? 'nullable|numeric|between:-90,90' : 'prohibited',
        'gps_lng' => $gps ? 'nullable|numeric|between:-180,180' : 'prohibited',
        'fields' => 'array',
        'fields.*.field_definition_id' => 'required|integer|exists:business_listing_field_definitions,id',
    ], []);
}

public function authorize(): bool
{
    return ! BusinessListing::where('user_id', $this->user()->id)->exists();
}
```

- [ ] **Step 22.2: UpdateBusinessListingRequest** — same rules; authorize via policy.

- [ ] **Step 22.3: Controller**

```php
public function show(): JsonResponse
{
    $listing = BusinessListing::where('user_id', $this->user()->id)
        ->with(['fieldValues.definition'])
        ->firstOrFail();
    return ApiResponse::ok(new MyBusinessListingResource($listing));
}

public function store(StoreBusinessListingRequest $request, ListingService $service): JsonResponse
{
    $listing = $service->submit($request->user(), $request->validated(), $request->fields ?? []);
    return ApiResponse::ok(new MyBusinessListingResource($listing), [], 201);
}

public function update(UpdateBusinessListingRequest $request, ListingService $service): JsonResponse
{
    $listing = BusinessListing::where('user_id', $request->user()->id)->firstOrFail();
    abort_if($listing->isUnlisted(), 403);

    $listing = $listing->isRejected()
        ? $service->resubmit($listing, $request->validated(), $request->fields ?? [])
        : $service->update($listing, $request->validated(), $request->fields ?? []);

    return ApiResponse::ok(new MyBusinessListingResource($listing));
}

public function formSchema(): JsonResponse
{
    return ApiResponse::ok(new BusinessListingFormSchemaResource(
        BusinessListingFieldDefinition::where('is_active', true)->orderBy('sort_order')->get()
    ));
}
```

### Task 23: Resources for form schema

`BusinessListingFormSchemaResource::toArray()` returns the structure documented in spec §6.

### Task 24: Public API tests

**Files:**
- Create: `tests/Feature/Api/V1/BusinessDirectory/PublicListingsTest.php`
- Create: `tests/Feature/Api/V1/BusinessDirectory/PublicListingDetailTest.php`

Cover envelope, pagination, search, filter, kill switch (404), bilingual `?lang=ne`.

### Task 25: Member API tests

**Files:**
- Create: `tests/Feature/Api/V1/Me/BusinessListingTest.php`
- Create: `tests/Feature/Api/V1/Me/FormSchemaTest.php`

Cover: GET 404 when no listing, POST creates pending, POST 422 when listing exists, PUT on rejected → pending, PUT on unlisted → 403.

### Task 26: API Sync + descriptions

- [ ] **Step 26.1: Run apis:sync**

```bash
php artisan apis:sync
```

- [ ] **Step 26.2: Add descriptions in `database/seeders/ApiEndpointDescriptionsSeeder.php`**

For each of:
- `GET /api/v1/business-directory/listings`
- `GET /api/v1/business-directory/listings/{slug}`
- `GET /api/v1/me/business-listing`
- `POST /api/v1/me/business-listing`
- `PUT /api/v1/me/business-listing`
- `GET /api/v1/me/business-listing/form-schema`

Add a row with summary + description following the existing seeder format.

- [ ] **Step 26.3: Run + commit + open Phase 7 PR**

```bash
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
git add ...
git commit -m "feat(business-directory): tenant API endpoints + tester sync"
git push && gh pr create
```

---

## PHASE 8 — Notifications + Bilingual Strings (Tasks 27–28)

End-state: every state transition fires the right notification with bilingual title/body.

### Task 27: Notifier service + lang strings

**Files:**
- Create: `app/Services/Notifications/BusinessDirectoryNotifier.php`
- Modify: `lang/en/business_directory.php`
- Modify: `lang/ne/business_directory.php`
- Modify: `app/Services/BusinessDirectory/ListingService.php` — call notifier from each transition

- [ ] **Step 27.1: Notifier**

Wraps `NotificationDispatcher` with module-specific helpers:

```php
public function submitted(BusinessListing $listing): void
{
    // notify all admins with business_directory.moderate permission
}

public function approved(BusinessListing $listing): void
{
    $this->dispatcher->dispatch([
        'user_id' => $listing->user_id,
        'type' => 'business_listing_approved',
        'audience_tier' => 'member',
        'title_en' => $this->translate('business_directory.notify.approved.title', 'en'),
        'title_ne' => $this->translate('business_directory.notify.approved.title', 'ne'),
        'body_en' => $this->translate('business_directory.notify.approved.body', 'en'),
        'body_ne' => $this->translate('business_directory.notify.approved.body', 'ne'),
        'link' => '/you/my-business-listing',
        'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
    ]);
}

// rejected, unlisted, relisted similarly
```

- [ ] **Step 27.2: Lang strings**

Both `lang/en/business_directory.php` and `lang/ne/business_directory.php`:

```php
return [
    'notify' => [
        'approved' => ['title' => '...', 'body' => '...'],
        'rejected' => ['title' => '...', 'body' => '...'],
        'submitted' => ['title' => '...', 'body' => '...'],
        'relisted' => ['title' => '...', 'body' => '...'],
        // 'unlisted' already exists
    ],
    'flash' => [
        'submitted' => '...',
        'approved' => '...',
        'rejected' => '...',
        'unlisted' => '...',
        'relisted' => '...',
        'updated' => '...',
        'resubmitted' => '...',
        'settings_saved' => '...',
    ],
];
```

- [ ] **Step 27.3: Wire notifier into `ListingService`**

In each of `submit`, `approve`, `reject`, `unlist`, `relist`, call the notifier after the audit log write.

- [ ] **Step 27.4: Tests** — `BusinessDirectoryNotifierTest` asserts each transition produces the correct `Notification` row.

### Task 28: Final integration test + Phase 8 PR

**Files:**
- Create: `tests/Feature/BusinessDirectory/EndToEndTest.php`

- [ ] **Step 28.1: E2E test**

Walks through: install module → seed defaults → member submits via API → admin sees pending in Index → admin approves → public API returns it → public web detail page renders → admin unlists → public 404s.

- [ ] **Step 28.2: Commit + final PR**

```bash
git push
gh pr create --title "feat(business-directory): notifications + e2e integration"
```

---

## Self-Review Notes

- ✅ All 8 spec phases mapped to tasks (T1-3 → schema, T5-7 → service, T8-10 → seeder/permissions, T11-14 → admin, T15-17 → member, T18-20 → public, T21-26 → API, T27-28 → notifications)
- ✅ Build sequence matches spec §10
- ✅ All 6 API endpoints listed with concrete file paths
- ✅ API tester sync (CLAUDE.md non-negotiable) explicitly handled in T26
- ✅ Singular `/you/my-business-listing` URL fix in T12.3
- ✅ One-listing-per-member enforced via `unique(user_id)` in T1 + factory authorize in T22
- ✅ Status enum values consistent across migration, model constants, factory states, policy

## Execution Notes

Plan is complete. Per user instruction "no stops", proceeding directly to execution via subagent-driven-development with one subagent per Task. Tasks within a phase can be sequenced; phases gate each other (Phase 1 unblocks Phase 2, etc.).

**Total estimated changes:** ~50 files modified or created, ~30 tests, 6 PRs (one per Phase, except Phases 1-3 collapse into a single foundation PR).
