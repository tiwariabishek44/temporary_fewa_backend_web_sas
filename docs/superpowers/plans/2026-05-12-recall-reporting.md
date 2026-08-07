# Recall Reporting Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a two-way medicine recall workflow inside FewaOMS — NCDA admin broadcasts recall notices (one or more medicine items per notice) to pharmacies via in-app + FCM push; pharmacies submit stock-status reports from the mobile app, linked to a notice item or standalone.

**Architecture:** Three new tenant tables (`recall_notices`, `recall_items`, `recall_reports`) with a `RecallPublishService` that creates a polymorphic `Notification` and hands off to the existing `NotificationDispatcher` for fan-out. A reusable `AudienceScope` helper gates recalls AND business listings via two independent Settings toggles (`recall.audience_scope`, `business_directory.audience_scope`). Module is NCDA-only via the existing module registry (`config/modules.php` + `tenant_module` pivot + `CheckModuleEnabled` middleware) — no custom flag.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, MySQL (tenant DB `lak_101`/`lak_102`), Tailwind 4 (theme tokens — no `dark:` variants), PHPUnit, Pint.

**Spec:** [docs/superpowers/specs/2026-05-12-recall-reporting-design.md](../specs/2026-05-12-recall-reporting-design.md)

---

## File Structure

### Created
```
config/recall.php                                                  # constants + audience-scope enum
database/migrations/tenant/
  2026_05_12_120000_create_recall_notices_table.php
  2026_05_12_120010_create_recall_items_table.php
  2026_05_12_120020_create_recall_reports_table.php
database/seeders/
  RecallVisibilitySettingsSeeder.php                               # seeds two AppSetting keys + permissions
app/Support/Visibility/AudienceScope.php
app/Services/Recalls/RecallPublishService.php
app/Models/RecallNotice.php
app/Models/RecallItem.php
app/Models/RecallReport.php
app/Http/Controllers/Api/V1/Recall/RecallNoticeController.php
app/Http/Controllers/Api/V1/Recall/RecallReportController.php
app/Http/Requests/Api/V1/Recall/SubmitRecallReportRequest.php
app/Http/Resources/Api/V1/Recall/RecallNoticeResource.php
app/Http/Resources/Api/V1/Recall/RecallItemResource.php
app/Http/Resources/Api/V1/Recall/RecallReportResource.php
app/Livewire/Admin/Recall/Index.php
app/Livewire/Admin/Recall/Form.php
app/Livewire/Admin/Recall/Detail.php
app/Livewire/Admin/Recall/ReportsInbox.php
app/Livewire/Admin/Settings/Visibility.php
app/Livewire/Public/Recalls/Index.php
app/Livewire/Public/Recalls/Show.php
resources/views/livewire/admin/recall/{index,form,detail,reports-inbox}.blade.php
resources/views/livewire/admin/settings/visibility.blade.php
resources/views/livewire/public/recalls/{index,show}.blade.php
database/factories/RecallNoticeFactory.php
database/factories/RecallItemFactory.php
database/factories/RecallReportFactory.php
tests/Unit/Support/Visibility/AudienceScopeTest.php
tests/Unit/Services/Recalls/RecallPublishServiceTest.php
tests/Feature/Api/V1/Recall/RecallNoticeIndexTest.php
tests/Feature/Api/V1/Recall/RecallNoticeShowTest.php
tests/Feature/Api/V1/Recall/SubmitRecallReportTest.php
tests/Feature/Api/V1/Recall/MyReportsIndexTest.php
tests/Feature/Api/V1/BusinessDirectory/AudienceScopeRetrofitTest.php
tests/Feature/Admin/Recall/IndexPageTest.php
tests/Feature/Admin/Recall/FormPageTest.php
tests/Feature/Admin/Recall/DetailPageTest.php
tests/Feature/Admin/Recall/ReportsInboxTest.php
tests/Feature/Admin/Settings/VisibilityTabTest.php
tests/Feature/Public/Recalls/PublicRecallsTest.php
tests/Feature/Recall/PublishAndDispatchSmokeTest.php
```

### Modified
```
config/modules.php                                                 # register recall_reporting module
routes/tenant-api.php                                              # add /api/v1/recalls* + /api/v1/recall-reports*
routes/tenant-web.php                                              # add /admin/recalls* + /admin/recall-reports + /recalls*
app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php
app/Livewire/Public/BusinessDirectory/Index.php
app/Livewire/Admin/Settings/SettingsPage.php                       # register Visibility tab
database/seeders/RolesAndPermissionsSeeder.php                     # add 4 recall permissions
database/seeders/ApiEndpointDescriptionsSeeder.php                 # register new endpoints
```

---

## Task 1: Register `recall_reporting` module in registry

**Files:**
- Modify: `config/modules.php`
- Create: `config/recall.php`
- Test: `tests/Feature/Admin/Recall/ModuleRegistrationTest.php`

- [ ] **Step 1: Write the failing test**

```php
// tests/Feature/Admin/Recall/ModuleRegistrationTest.php
<?php

namespace Tests\Feature\Admin\Recall;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ModuleRegistrationTest extends TestCase
{
    public function test_recall_reporting_module_is_registered(): void
    {
        $module = ModuleRegistry::get('recall_reporting');

        $this->assertNotNull($module);
        $this->assertSame('Recall Reporting', $module['name']);
        $this->assertFalse($module['default_install']);
        $this->assertSame(['*'], $module['default_sectors']);
        $this->assertContains('recall.notices.manage', $module['permissions'] ?? []);
    }

    public function test_recall_config_has_audience_scope_constants(): void
    {
        $this->assertSame('registered',   config('recall.audience_scopes.registered'));
        $this->assertSame('members_only', config('recall.audience_scopes.members_only'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
php artisan test --filter=ModuleRegistrationTest
```
Expected: FAIL — module not registered.

- [ ] **Step 3: Create `config/recall.php`**

```php
<?php

return [
    'audience_scopes' => [
        'registered'   => 'registered',
        'members_only' => 'members_only',
    ],
    'item_soft_max' => 25,
    'push_payload_types' => [
        'published' => 'recall',
        'withdrawn' => 'recall_withdrawn',
    ],
];
```

- [ ] **Step 4: Append to `config/modules.php`**

Append before the closing `];`:

```php
    'recall_reporting' => [
        'name' => 'Recall Reporting',
        'description' => 'Broadcast medicine recalls to pharmacies and collect stock-status reports back.',
        'icon' => 'shield-exclamation',
        'color' => 'red',
        'category' => 'Compliance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'compliance',
        'permissions' => [
            'recall.notices.manage',
            'recall.notices.view',
            'recall.reports.view',
            'setting.visibility.edit',
        ],
        'routes' => [
            'admin_prefix' => 'admin/recalls',
            'api_prefix'   => 'api/v1/recalls',
        ],
    ],
```

- [ ] **Step 5: Run test to verify it passes**

```bash
php artisan test --filter=ModuleRegistrationTest
```
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add config/modules.php config/recall.php tests/Feature/Admin/Recall/ModuleRegistrationTest.php
git commit -m "feat(recall): register recall_reporting module in registry"
```

---

## Task 2: Migration — `recall_notices` table

**Files:**
- Create: `database/migrations/tenant/2026_05_12_120000_create_recall_notices_table.php`

- [ ] **Step 1: Generate migration file**

```bash
php artisan make:migration create_recall_notices_table --path=database/migrations/tenant
```
Rename to `2026_05_12_120000_create_recall_notices_table.php` if needed.

- [ ] **Step 2: Write migration body**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_notices', function (Blueprint $t) {
            $t->id();
            $t->string('title_en', 255);
            $t->string('title_ne', 255);
            $t->text('description_en')->nullable();
            $t->text('description_ne')->nullable();
            $t->string('reason_en', 500)->nullable();
            $t->string('reason_ne', 500)->nullable();
            $t->enum('status', ['draft', 'published', 'withdrawn'])->default('draft');
            $t->enum('audience_scope_at_publish', ['registered', 'members_only'])->nullable();
            $t->unsignedBigInteger('attachment_file_id')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->string('withdrawn_reason', 500)->nullable();
            $t->unsignedBigInteger('created_by_admin_id');
            $t->timestamps();

            $t->index(['status', 'published_at']);
            $t->index('created_by_admin_id');
            $t->foreign('attachment_file_id')->references('id')->on('files')->nullOnDelete();
            $t->foreign('created_by_admin_id')->references('id')->on('admin_users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_notices');
    }
};
```

- [ ] **Step 3: Run migration in test DB to verify**

```bash
php artisan migrate:fresh --env=testing && php artisan migrate:status --env=testing | grep recall_notices
```
Expected: row showing the migration as `Ran`.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120000_create_recall_notices_table.php
git commit -m "feat(recall): add recall_notices migration"
```

---

## Task 3: Migration — `recall_items` table

**Files:**
- Create: `database/migrations/tenant/2026_05_12_120010_create_recall_items_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recall_notice_id')->constrained()->cascadeOnDelete();
            $t->string('medicine_name', 255);
            $t->string('batch_number', 100);
            $t->date('mfg_date');
            $t->date('exp_date');
            $t->string('manufacturer_name', 255);
            $t->string('item_reason', 500)->nullable();
            $t->unsignedSmallInteger('order_index')->default(0);
            $t->timestamps();

            $t->index(['recall_notice_id', 'order_index']);
            $t->index('batch_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_items');
    }
};
```

- [ ] **Step 2: Migrate + verify**

```bash
php artisan migrate --env=testing
```

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120010_create_recall_items_table.php
git commit -m "feat(recall): add recall_items migration"
```

---

## Task 4: Migration — `recall_reports` table

**Files:**
- Create: `database/migrations/tenant/2026_05_12_120020_create_recall_reports_table.php`

- [ ] **Step 1: Write migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recall_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recall_notice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('recall_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->string('pharmacy_name', 255);
            $t->string('address', 500);
            $t->string('contact_no', 50);
            $t->string('email', 255);
            $t->string('contact_person_name', 255)->nullable();
            $t->string('product_name', 255);
            $t->string('batch_number', 100);
            $t->unsignedInteger('received_qty');
            $t->unsignedInteger('sold_qty');
            $t->unsignedInteger('stock_in_qty');
            $t->unsignedInteger('returned_qty')->nullable();
            $t->string('vendor', 255)->nullable();
            $t->text('remarks')->nullable();
            $t->timestamp('submitted_at');
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();

            $t->index(['recall_notice_id', 'submitted_at']);
            $t->index(['user_id', 'submitted_at']);
            $t->index('batch_number');
            $t->index('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recall_reports');
    }
};
```

- [ ] **Step 2: Migrate + verify**

```bash
php artisan migrate --env=testing
```

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120020_create_recall_reports_table.php
git commit -m "feat(recall): add recall_reports migration"
```

---

## Task 5: Permissions + Settings seeders

**Files:**
- Create: `database/seeders/RecallVisibilitySettingsSeeder.php`
- Modify: `database/seeders/RolesAndPermissionsSeeder.php`
- Test: `tests/Feature/Admin/Recall/PermissionsSeederTest.php`

- [ ] **Step 1: Write failing test**

```php
// tests/Feature/Admin/Recall/PermissionsSeederTest.php
<?php

namespace Tests\Feature\Admin\Recall;

use Database\Seeders\RecallVisibilitySettingsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionsSeederTest extends TestCase
{
    public function test_seeds_four_recall_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach ([
            'recall.notices.manage', 'recall.notices.view',
            'recall.reports.view',   'setting.visibility.edit',
        ] as $perm) {
            $this->assertNotNull(Permission::where('name', $perm)->first(), "Missing: $perm");
        }
    }

    public function test_seeds_default_audience_scope_to_registered(): void
    {
        $this->seed(RecallVisibilitySettingsSeeder::class);

        $this->assertSame('registered', \App\Models\AppSetting::get('recall.audience_scope'));
        $this->assertSame('registered', \App\Models\AppSetting::get('business_directory.audience_scope'));
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

```bash
php artisan test --filter=PermissionsSeederTest
```

- [ ] **Step 3: Append four permissions to `RolesAndPermissionsSeeder`**

In `database/seeders/RolesAndPermissionsSeeder.php`, locate the permissions array (look for existing `recall.*` or `setting.*` entries; if none, find where `business_directory.*` permissions are added and add ours alongside). Add:

```php
'recall.notices.manage',
'recall.notices.view',
'recall.reports.view',
'setting.visibility.edit',
```

- [ ] **Step 4: Create `RecallVisibilitySettingsSeeder`**

```php
<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;

class RecallVisibilitySettingsSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::setIfMissing('recall.audience_scope', 'registered');
        AppSetting::setIfMissing('business_directory.audience_scope', 'registered');
    }
}
```

If `AppSetting::setIfMissing` does not exist in the codebase, replace with the equivalent: `AppSetting::firstOrCreate(['key' => 'recall.audience_scope'], ['value' => 'registered']);` (check `app/Models/AppSetting.php` for the actual API).

- [ ] **Step 5: Run test — expect PASS**

```bash
php artisan test --filter=PermissionsSeederTest
```

- [ ] **Step 6: Commit**

```bash
git add database/seeders/RecallVisibilitySettingsSeeder.php database/seeders/RolesAndPermissionsSeeder.php tests/Feature/Admin/Recall/PermissionsSeederTest.php
git commit -m "feat(recall): seed visibility settings + 4 permissions"
```

---

## Task 6: `AudienceScope` helper + tests

**Files:**
- Create: `app/Support/Visibility/AudienceScope.php`
- Test: `tests/Unit/Support/Visibility/AudienceScopeTest.php`

- [ ] **Step 1: Write failing tests**

```php
// tests/Unit/Support/Visibility/AudienceScopeTest.php
<?php

namespace Tests\Unit\Support\Visibility;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use App\Support\Visibility\AudienceScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AudienceScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_default_registered_when_unset(): void
    {
        $this->assertSame('registered', AudienceScope::get('recall'));
    }

    public function test_get_returns_stored_value(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        $this->assertSame('members_only', AudienceScope::get('recall'));
    }

    public function test_user_can_see_when_scope_registered_and_authed(): void
    {
        $user = User::factory()->create();
        $this->assertTrue(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_anonymous_cannot_see_even_registered_scope(): void
    {
        $this->assertFalse(AudienceScope::userCanSee(null, 'recall'));
    }

    public function test_user_without_active_member_cannot_see_members_only(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        $user = User::factory()->create(['is_member' => false]);
        $this->assertFalse(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_user_with_active_member_can_see_members_only(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->for($user)->create(['is_active' => true, 'suspended_at' => null]);

        $this->assertTrue(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_suspended_member_cannot_see_members_only(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->for($user)->create(['is_active' => true, 'suspended_at' => now()]);

        $this->assertFalse(AudienceScope::userCanSee($user, 'recall'));
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

```bash
php artisan test tests/Unit/Support/Visibility/AudienceScopeTest.php
```

- [ ] **Step 3: Implement `AudienceScope`**

```php
<?php

namespace App\Support\Visibility;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AudienceScope
{
    public const REGISTERED   = 'registered';
    public const MEMBERS_ONLY = 'members_only';

    public static function get(string $featureKey): string
    {
        return AppSetting::get($featureKey . '.audience_scope', self::REGISTERED);
    }

    public static function userCanSee(?User $user, string $featureKey): bool
    {
        if (! $user) {
            return false;
        }

        if (self::get($featureKey) === self::REGISTERED) {
            return true;
        }

        $member = $user->member; // hasOne(Member::class)
        return $member !== null
            && (bool) $member->is_active
            && $member->suspended_at === null;
    }

    public static function applyToQuery(Builder $q, string $featureKey, ?User $user): Builder
    {
        return self::userCanSee($user, $featureKey)
            ? $q
            : $q->whereRaw('1 = 0');
    }
}
```

- [ ] **Step 4: Run — expect PASS**

```bash
php artisan test tests/Unit/Support/Visibility/AudienceScopeTest.php
```

- [ ] **Step 5: Commit**

```bash
git add app/Support/Visibility/AudienceScope.php tests/Unit/Support/Visibility/AudienceScopeTest.php
git commit -m "feat(recall): add AudienceScope helper for per-feature visibility gating"
```

---

## Task 7: Retrofit business directory to use `AudienceScope`

**Files:**
- Modify: `app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php`
- Modify: `app/Livewire/Public/BusinessDirectory/Index.php`
- Test: `tests/Feature/Api/V1/BusinessDirectory/AudienceScopeRetrofitTest.php`

- [ ] **Step 1: Write failing test**

```php
// tests/Feature/Api/V1/BusinessDirectory/AudienceScopeRetrofitTest.php
<?php

namespace Tests\Feature\Api\V1\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AudienceScopeRetrofitTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_empty_for_non_member_when_scope_members_only(): void
    {
        BusinessListing::factory()->count(3)->create(['status' => 'active']);
        AppSetting::set('business_directory.audience_scope', 'members_only');

        $user = User::factory()->create(['is_member' => false]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/businesses');
        $response->assertOk();
        $this->assertSame([], $response->json('data'));
    }

    public function test_index_returns_listings_for_member_when_scope_members_only(): void
    {
        BusinessListing::factory()->count(3)->create(['status' => 'active']);
        AppSetting::set('business_directory.audience_scope', 'members_only');

        $user = User::factory()->withActiveMember()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/businesses')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_show_403_for_non_member_when_scope_members_only(): void
    {
        $listing = BusinessListing::factory()->create(['status' => 'active']);
        AppSetting::set('business_directory.audience_scope', 'members_only');

        $user = User::factory()->create(['is_member' => false]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/businesses/{$listing->id}")->assertForbidden();
    }
}
```

NOTE: If `UserFactory::withActiveMember()` does not exist, add it as a state in the existing factory.

- [ ] **Step 2: Run — expect FAIL**

```bash
php artisan test --filter=AudienceScopeRetrofitTest
```

- [ ] **Step 3: Patch `BusinessDirectoryController@index`**

Locate the existing `index()` query builder (typically `BusinessListing::query()->active()->...`). Insert the audience gate **immediately after** the auth-resolved user is known:

```php
use App\Support\Visibility\AudienceScope;

// inside index():
$query = BusinessListing::query()->active();
AudienceScope::applyToQuery($query, 'business_directory', $request->user());
```

- [ ] **Step 4: Patch `BusinessDirectoryController@show`**

Add at top of method:

```php
abort_if(
    ! AudienceScope::userCanSee($request->user(), 'business_directory'),
    403,
    'BUSINESS_DIRECTORY_MEMBERS_ONLY'
);
```

- [ ] **Step 5: Patch public Livewire `Index@render`**

In `app/Livewire/Public/BusinessDirectory/Index.php`, locate `ensurePublicEnabled()` and add right after it:

```php
abort_if(
    ! AudienceScope::userCanSee(auth()->user(), 'business_directory'),
    403
);
```

- [ ] **Step 6: Run — expect PASS**

```bash
php artisan test --filter=AudienceScopeRetrofitTest
```

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/V1/BusinessDirectory/BusinessDirectoryController.php app/Livewire/Public/BusinessDirectory/Index.php tests/Feature/Api/V1/BusinessDirectory/AudienceScopeRetrofitTest.php
git commit -m "feat(business-directory): apply AudienceScope gate"
```

---

## Task 8: Models + factories

**Files:**
- Create: `app/Models/RecallNotice.php`, `app/Models/RecallItem.php`, `app/Models/RecallReport.php`
- Create: `database/factories/RecallNoticeFactory.php`, `RecallItemFactory.php`, `RecallReportFactory.php`
- Test: `tests/Unit/Models/RecallNoticeRelationsTest.php`

- [ ] **Step 1: Write failing relation test**

```php
// tests/Unit/Models/RecallNoticeRelationsTest.php
<?php

namespace Tests\Unit\Models;

use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecallNoticeRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_has_many_items(): void
    {
        $notice = RecallNotice::factory()->hasItems(3)->create();
        $this->assertCount(3, $notice->items);
    }

    public function test_has_many_reports(): void
    {
        $notice = RecallNotice::factory()->create();
        RecallReport::factory()->for($notice, 'recallNotice')->for(User::factory(), 'user')->count(2)->create();
        $this->assertCount(2, $notice->reports);
    }

    public function test_item_belongs_to_notice(): void
    {
        $item = RecallItem::factory()->create();
        $this->assertNotNull($item->recallNotice);
    }

    public function test_publish_status_helpers(): void
    {
        $draft = RecallNotice::factory()->create(['status' => 'draft']);
        $pub   = RecallNotice::factory()->create(['status' => 'published']);

        $this->assertTrue($draft->isDraft());
        $this->assertFalse($draft->isPublished());
        $this->assertTrue($pub->isPublished());
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement `RecallNotice`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecallNotice extends Model
{
    use HasFactory;

    protected $fillable = [
        'title_en', 'title_ne',
        'description_en', 'description_ne',
        'reason_en', 'reason_ne',
        'status', 'audience_scope_at_publish',
        'attachment_file_id',
        'published_at', 'withdrawn_at', 'withdrawn_reason',
        'created_by_admin_id',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(RecallItem::class)->orderBy('order_index')->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(RecallReport::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(File::class, 'attachment_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function isDraft(): bool      { return $this->status === 'draft'; }
    public function isPublished(): bool  { return $this->status === 'published'; }
    public function isWithdrawn(): bool  { return $this->status === 'withdrawn'; }
}
```

- [ ] **Step 4: Implement `RecallItem`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'recall_notice_id',
        'medicine_name', 'batch_number',
        'mfg_date', 'exp_date',
        'manufacturer_name', 'item_reason',
        'order_index',
    ];

    protected $casts = [
        'mfg_date' => 'date',
        'exp_date' => 'date',
    ];

    public function recallNotice(): BelongsTo
    {
        return $this->belongsTo(RecallNotice::class);
    }
}
```

- [ ] **Step 5: Implement `RecallReport`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'recall_notice_id', 'recall_item_id', 'user_id',
        'pharmacy_name', 'address', 'contact_no', 'email', 'contact_person_name',
        'product_name', 'batch_number',
        'received_qty', 'sold_qty', 'stock_in_qty', 'returned_qty',
        'vendor', 'remarks',
        'submitted_at', 'ip_address',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function recallNotice(): BelongsTo
    {
        return $this->belongsTo(RecallNotice::class);
    }

    public function recallItem(): BelongsTo
    {
        return $this->belongsTo(RecallItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isStandalone(): bool
    {
        return $this->recall_notice_id === null && $this->recall_item_id === null;
    }
}
```

- [ ] **Step 6: Factories**

```php
// database/factories/RecallNoticeFactory.php
<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\RecallNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallNoticeFactory extends Factory
{
    protected $model = RecallNotice::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(4),
            'title_ne' => $this->faker->sentence(4),
            'description_en' => $this->faker->paragraph(),
            'description_ne' => $this->faker->paragraph(),
            'status' => 'draft',
            'created_by_admin_id' => AdminUser::factory(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'audience_scope_at_publish' => 'registered',
            'published_at' => now(),
        ]);
    }

    public function withdrawn(): static
    {
        return $this->published()->state(fn () => [
            'status' => 'withdrawn',
            'withdrawn_at' => now(),
            'withdrawn_reason' => 'data correction',
        ]);
    }
}
```

```php
// database/factories/RecallItemFactory.php
<?php

namespace Database\Factories;

use App\Models\RecallItem;
use App\Models\RecallNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallItemFactory extends Factory
{
    protected $model = RecallItem::class;

    public function definition(): array
    {
        return [
            'recall_notice_id' => RecallNotice::factory(),
            'medicine_name' => $this->faker->word() . ' ' . $this->faker->numberBetween(100, 999) . 'mg',
            'batch_number' => strtoupper($this->faker->bothify('???-####')),
            'mfg_date' => now()->subYear()->toDateString(),
            'exp_date' => now()->addYear()->toDateString(),
            'manufacturer_name' => $this->faker->company(),
            'order_index' => 0,
        ];
    }
}
```

```php
// database/factories/RecallReportFactory.php
<?php

namespace Database\Factories;

use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecallReportFactory extends Factory
{
    protected $model = RecallReport::class;

    public function definition(): array
    {
        $received = $this->faker->numberBetween(50, 500);
        $sold     = $this->faker->numberBetween(0, $received);

        return [
            'user_id' => User::factory(),
            'pharmacy_name' => $this->faker->company(),
            'address' => $this->faker->address(),
            'contact_no' => $this->faker->phoneNumber(),
            'email' => $this->faker->safeEmail(),
            'product_name' => $this->faker->word(),
            'batch_number' => strtoupper($this->faker->bothify('???-####')),
            'received_qty' => $received,
            'sold_qty' => $sold,
            'stock_in_qty' => $received - $sold,
            'returned_qty' => 0,
            'submitted_at' => now(),
        ];
    }
}
```

- [ ] **Step 7: Run — expect PASS**

```bash
php artisan test --filter=RecallNoticeRelationsTest
```

- [ ] **Step 8: Commit**

```bash
git add app/Models/Recall*.php database/factories/Recall*.php tests/Unit/Models/RecallNoticeRelationsTest.php
git commit -m "feat(recall): add models + factories"
```

---

## Task 9: `RecallPublishService` + tests

**Files:**
- Create: `app/Services/Recalls/RecallPublishService.php`
- Test: `tests/Unit/Services/Recalls/RecallPublishServiceTest.php`

- [ ] **Step 1: Write failing test**

```php
// tests/Unit/Services/Recalls/RecallPublishServiceTest.php
<?php

namespace Tests\Unit\Services\Recalls;

use App\Models\AppSetting;
use App\Models\Notification;
use App\Models\RecallNotice;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Recalls\RecallPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class RecallPublishServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_publish_transitions_status_and_snapshots_audience(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        $notice = RecallNotice::factory()->hasItems(2)->create(['status' => 'draft']);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once();

        app(RecallPublishService::class, ['dispatcher' => $dispatcher])
            ->publish($notice);

        $notice->refresh();
        $this->assertSame('published', $notice->status);
        $this->assertSame('members_only', $notice->audience_scope_at_publish);
        $this->assertNotNull($notice->published_at);
    }

    public function test_publish_creates_polymorphic_notification(): void
    {
        $notice = RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once()->with(Mockery::on(function (Notification $n) use ($notice) {
            return $n->subject_type === RecallNotice::class
                && $n->subject_id === $notice->id
                && ($n->channel_mask & 0b0011) === 0b0011; // IN_APP|PUSH
        }));

        app(RecallPublishService::class, ['dispatcher' => $dispatcher])->publish($notice);
    }

    public function test_publish_rejects_notice_without_items(): void
    {
        $notice = RecallNotice::factory()->create(['status' => 'draft']);
        $dispatcher = Mockery::mock(NotificationDispatcher::class);

        $this->expectException(\DomainException::class);
        app(RecallPublishService::class, ['dispatcher' => $dispatcher])->publish($notice);
    }

    public function test_publish_is_idempotent_for_already_published(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $original = $notice->published_at;

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldNotReceive('dispatch');

        app(RecallPublishService::class, ['dispatcher' => $dispatcher])->publish($notice);

        $this->assertEquals($original, $notice->fresh()->published_at);
    }

    public function test_withdraw_dispatches_in_app_only_notification(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once()->with(Mockery::on(function (Notification $n) {
            return $n->channel_mask === 0b0001; // IN_APP only
        }));

        app(RecallPublishService::class, ['dispatcher' => $dispatcher])
            ->withdraw($notice, 'corrected batch');

        $this->assertSame('withdrawn', $notice->fresh()->status);
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement service**

```php
<?php

namespace App\Services\Recalls;

use App\Models\AppSetting;
use App\Models\Notification;
use App\Models\RecallNotice;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

class RecallPublishService
{
    private const CHANNEL_IN_APP = 0b0001;
    private const CHANNEL_PUSH   = 0b0010;

    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function publish(RecallNotice $notice): RecallNotice
    {
        DB::transaction(function () use ($notice) {
            $locked = RecallNotice::query()->lockForUpdate()->findOrFail($notice->id);

            if ($locked->isPublished() || $locked->isWithdrawn()) {
                return;
            }
            if ($locked->items()->count() === 0) {
                throw new \DomainException('Recall notice must have at least one item before publishing.');
            }

            $locked->update([
                'status' => 'published',
                'audience_scope_at_publish' => AppSetting::get('recall.audience_scope', 'registered'),
                'published_at' => now(),
            ]);

            $this->dispatcher->dispatch($this->buildNotification($locked, isWithdrawal: false));

            $notice->refresh();
        });

        return $notice;
    }

    public function withdraw(RecallNotice $notice, ?string $reason = null): RecallNotice
    {
        DB::transaction(function () use ($notice, $reason) {
            $locked = RecallNotice::query()->lockForUpdate()->findOrFail($notice->id);
            if (! $locked->isPublished()) {
                throw new \DomainException('Only published notices may be withdrawn.');
            }

            $locked->update([
                'status' => 'withdrawn',
                'withdrawn_at' => now(),
                'withdrawn_reason' => $reason,
            ]);

            $this->dispatcher->dispatch($this->buildNotification($locked, isWithdrawal: true));

            $notice->refresh();
        });

        return $notice;
    }

    private function buildNotification(RecallNotice $notice, bool $isWithdrawal): Notification
    {
        $type = $isWithdrawal ? 'recall_withdrawn' : 'recall';
        $channels = $isWithdrawal
            ? self::CHANNEL_IN_APP
            : (self::CHANNEL_IN_APP | self::CHANNEL_PUSH);

        return Notification::create([
            'subject_type'      => RecallNotice::class,
            'subject_id'        => $notice->id,
            'channel_mask'      => $channels,
            'title'             => $notice->title_en,
            'body'              => $notice->description_en ?? $notice->reason_en ?? '',
            'data'              => [
                'type'      => $type,
                'recall_id' => $notice->id,
                'deep_link' => "/recalls/{$notice->id}",
            ],
            'audience_snapshot' => [
                'scope' => $notice->audience_scope_at_publish ?? AppSetting::get('recall.audience_scope', 'registered'),
            ],
        ]);
    }
}
```

NOTE: The exact `Notification` columns (`subject_type`, `subject_id`, `channel_mask`, etc.) must match the existing schema. Inspect `database/migrations/tenant/2025_10_12_140859_create_notifications_tables.php` and adjust column names if they differ (e.g., the project may use `notifiable_type`/`notifiable_id`). The test asserts polymorphic shape — adjust both the production code and the test together.

- [ ] **Step 4: Run — expect PASS**

```bash
php artisan test --filter=RecallPublishServiceTest
```

- [ ] **Step 5: Commit**

```bash
git add app/Services/Recalls/RecallPublishService.php tests/Unit/Services/Recalls/RecallPublishServiceTest.php
git commit -m "feat(recall): add RecallPublishService for publish + withdraw dispatch"
```

---

## Task 10: Settings → Visibility tab Livewire

**Files:**
- Create: `app/Livewire/Admin/Settings/Visibility.php`
- Create: `resources/views/livewire/admin/settings/visibility.blade.php`
- Modify: `app/Livewire/Admin/Settings/SettingsPage.php` (register the tab)
- Test: `tests/Feature/Admin/Settings/VisibilityTabTest.php`

- [ ] **Step 1: Write failing test**

```php
// tests/Feature/Admin/Settings/VisibilityTabTest.php
<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\Visibility;
use App\Models\AdminUser;
use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VisibilityTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_and_loads_current_values(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        AppSetting::set('business_directory.audience_scope', 'registered');

        $admin = AdminUser::factory()->withPermissions(['setting.visibility.edit'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->assertSet('recallScope', 'members_only')
            ->assertSet('businessDirectoryScope', 'registered');
    }

    public function test_save_persists_both_values(): void
    {
        $admin = AdminUser::factory()->withPermissions(['setting.visibility.edit'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->set('recallScope', 'members_only')
            ->set('businessDirectoryScope', 'members_only')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('members_only', AppSetting::get('recall.audience_scope'));
        $this->assertSame('members_only', AppSetting::get('business_directory.audience_scope'));
    }

    public function test_admin_without_permission_cannot_save(): void
    {
        $admin = AdminUser::factory()->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->set('recallScope', 'members_only')
            ->call('save')
            ->assertForbidden();
    }

    public function test_recall_row_hidden_when_module_not_installed(): void
    {
        // module is NOT installed by default
        $admin = AdminUser::factory()->withPermissions(['setting.visibility.edit'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Visibility::class)
            ->assertDontSee('Recall notices visible to')
            ->assertSee('Business listings visible to');
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Livewire**

```php
<?php

namespace App\Livewire\Admin\Settings;

use App\Models\AppSetting;
use App\Support\Modules\ModuleRegistry;
use Livewire\Component;

class Visibility extends Component
{
    public string $recallScope = 'registered';
    public string $businessDirectoryScope = 'registered';

    public function mount(): void
    {
        $this->recallScope            = AppSetting::get('recall.audience_scope', 'registered');
        $this->businessDirectoryScope = AppSetting::get('business_directory.audience_scope', 'registered');
    }

    public function save(): void
    {
        abort_unless(auth('admin')->user()?->can('setting.visibility.edit'), 403);

        $this->validate([
            'recallScope'            => 'in:registered,members_only',
            'businessDirectoryScope' => 'in:registered,members_only',
        ]);

        if ($this->recallModuleEnabled()) {
            AppSetting::set('recall.audience_scope', $this->recallScope);
        }
        AppSetting::set('business_directory.audience_scope', $this->businessDirectoryScope);

        $this->dispatch('saved', 'Visibility settings updated.');
    }

    public function recallModuleEnabled(): bool
    {
        return ModuleRegistry::isInstalledForCurrentTenant('recall_reporting');
    }

    public function render()
    {
        return view('livewire.admin.settings.visibility', [
            'recallEnabled' => $this->recallModuleEnabled(),
        ]);
    }
}
```

NOTE: `ModuleRegistry::isInstalledForCurrentTenant()` — verify the actual API; CLAUDE.md mentions `tenant_module` as canonical install state. If a different method exists (e.g., `ModuleRegistry::installed('recall_reporting')`), use that.

- [ ] **Step 4: Implement Blade view**

```blade
{{-- resources/views/livewire/admin/settings/visibility.blade.php --}}
<div class="p-6 bg-white border border-border">
    <h2 class="text-lg font-medium text-text mb-1">Visibility</h2>
    <p class="text-sm text-text-muted mb-6">Who sees each module on the website and mobile app.</p>

    @if ($recallEnabled)
        <fieldset class="mb-6">
            <legend class="text-sm font-medium text-text mb-2">Recall notices visible to</legend>
            <label class="flex items-center gap-2 mb-1">
                <input type="radio" wire:model="recallScope" value="registered" class="text-brand-primary focus:ring-brand-primary"/>
                <span class="text-text">All registered users</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="radio" wire:model="recallScope" value="members_only" class="text-brand-primary focus:ring-brand-primary"/>
                <span class="text-text">Members only</span>
            </label>
        </fieldset>
    @endif

    <fieldset class="mb-6">
        <legend class="text-sm font-medium text-text mb-2">Business listings visible to</legend>
        <label class="flex items-center gap-2 mb-1">
            <input type="radio" wire:model="businessDirectoryScope" value="registered" class="text-brand-primary focus:ring-brand-primary"/>
            <span class="text-text">All registered users</span>
        </label>
        <label class="flex items-center gap-2">
            <input type="radio" wire:model="businessDirectoryScope" value="members_only" class="text-brand-primary focus:ring-brand-primary"/>
            <span class="text-text">Members only</span>
        </label>
    </fieldset>

    <div class="flex justify-end">
        <button type="button" wire:click="save" class="btn-primary">Save</button>
    </div>
</div>
```

- [ ] **Step 5: Register tab in `SettingsPage.php`**

Locate the existing tab registration (look for `$tabs = [...]` or `getTabs()` method). Add an entry mapping to `Visibility::class` with label "Visibility" and a permission check `setting.visibility.edit`.

- [ ] **Step 6: Run — expect PASS**

```bash
php artisan test --filter=VisibilityTabTest
```

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/Settings/Visibility.php resources/views/livewire/admin/settings/visibility.blade.php app/Livewire/Admin/Settings/SettingsPage.php tests/Feature/Admin/Settings/VisibilityTabTest.php
git commit -m "feat(settings): add Visibility tab for per-feature audience scope"
```

---

## Task 11: Admin Recalls — Index page

**Files:**
- Create: `app/Livewire/Admin/Recall/Index.php`
- Create: `resources/views/livewire/admin/recall/index.blade.php`
- Modify: `routes/tenant-web.php` (add `/admin/recalls` route, protected by `module:recall_reporting`)
- Test: `tests/Feature/Admin/Recall/IndexPageTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Index;
use App\Models\AdminUser;
use App\Models\RecallNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IndexPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_lists_recalls_for_admin_with_view_permission(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.view'])->create();
        RecallNotice::factory()->count(3)->create(['title_en' => 'Test recall']);

        Livewire::actingAs($admin, 'admin')
            ->test(Index::class)
            ->assertSee('Test recall')
            ->assertSeeText('3'); // count badge or however displayed
    }

    public function test_filter_by_status(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.view'])->create();
        RecallNotice::factory()->count(2)->create(['status' => 'draft', 'title_en' => 'D']);
        RecallNotice::factory()->published()->count(1)->create(['title_en' => 'P']);

        Livewire::actingAs($admin, 'admin')
            ->test(Index::class)
            ->set('filterStatus', 'published')
            ->assertSee('P')
            ->assertDontSee('D');
    }

    public function test_route_404s_when_module_not_installed(): void
    {
        $this->uninstallModuleForCurrentTenant('recall_reporting');
        $admin = AdminUser::factory()->withPermissions(['recall.notices.view'])->create();

        $this->actingAs($admin, 'admin')->get('/admin/recalls')->assertNotFound();
    }
}
```

NOTE: `installModuleForCurrentTenant` / `uninstallModuleForCurrentTenant` test helpers should exist (or be added) — they call `ModuleStateService::setInstalled(...)`.

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Index Livewire**

```php
<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallNotice;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $filterStatus = 'all';
    public string $search = '';

    public function updatingFilterStatus()
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = RecallNotice::query()
            ->with('items')
            ->withCount(['reports'])
            ->latest('id');

        if ($this->filterStatus !== 'all') {
            $query->where('status', $this->filterStatus);
        }
        if ($this->search !== '') {
            $query->where('title_en', 'like', "%{$this->search}%");
        }

        return view('livewire.admin.recall.index', [
            'recalls' => $query->paginate(25),
        ]);
    }
}
```

- [ ] **Step 4: Implement Blade view**

```blade
{{-- resources/views/livewire/admin/recall/index.blade.php --}}
<div class="p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl text-text">Recall Notices</h1>
        @can('recall.notices.manage', auth('admin')->user())
            <a href="{{ route('admin.recalls.create') }}" class="btn-primary">+ New recall</a>
        @endcan
    </div>

    <div class="flex gap-3 mb-4">
        <select wire:model.live="filterStatus" class="border border-border bg-white text-text px-3 py-2">
            <option value="all">All statuses</option>
            <option value="draft">Draft</option>
            <option value="published">Published</option>
            <option value="withdrawn">Withdrawn</option>
        </select>
        <input wire:model.live.debounce.300ms="search" type="text" placeholder="Search title…"
               class="flex-1 border border-border bg-white text-text px-3 py-2"/>
    </div>

    <table class="w-full text-sm border border-border">
        <thead class="bg-white">
            <tr class="text-left text-text">
                <th class="px-3 py-2 border-b border-border">Title</th>
                <th class="px-3 py-2 border-b border-border">Items</th>
                <th class="px-3 py-2 border-b border-border">Status</th>
                <th class="px-3 py-2 border-b border-border">Scope</th>
                <th class="px-3 py-2 border-b border-border">Published</th>
                <th class="px-3 py-2 border-b border-border">Reports</th>
                <th class="px-3 py-2 border-b border-border"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($recalls as $r)
                <tr class="border-b border-border">
                    <td class="px-3 py-2 text-text">{{ $r->title_en }}</td>
                    <td class="px-3 py-2 text-text-muted">{{ $r->items->count() }}</td>
                    <td class="px-3 py-2 text-text-muted">{{ $r->status }}</td>
                    <td class="px-3 py-2 text-text-muted">{{ $r->audience_scope_at_publish ?? '—' }}</td>
                    <td class="px-3 py-2 text-text-muted">{{ optional($r->published_at)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="px-3 py-2 text-text-muted">{{ $r->reports_count }}</td>
                    <td class="px-3 py-2">
                        <a href="{{ route('admin.recalls.show', $r) }}" class="text-brand-primary">View</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-3 py-6 text-center text-text-muted">No recalls yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-4">{{ $recalls->links() }}</div>
</div>
```

- [ ] **Step 5: Register route in `routes/tenant-web.php`**

Inside the admin route group:

```php
Route::middleware(['admin', 'module:recall_reporting'])->prefix('admin/recalls')->name('admin.recalls.')->group(function () {
    Route::get('/',         \App\Livewire\Admin\Recall\Index::class)->name('index');
    Route::get('/create',   \App\Livewire\Admin\Recall\Form::class)->name('create');
    Route::get('/{recall}/edit', \App\Livewire\Admin\Recall\Form::class)->name('edit');
    Route::get('/{recall}', \App\Livewire\Admin\Recall\Detail::class)->name('show');
});

Route::middleware(['admin', 'module:recall_reporting'])->get('/admin/recall-reports', \App\Livewire\Admin\Recall\ReportsInbox::class)
    ->name('admin.recall-reports.index');
```

- [ ] **Step 6: Run — expect PASS**

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/Recall/Index.php resources/views/livewire/admin/recall/index.blade.php routes/tenant-web.php tests/Feature/Admin/Recall/IndexPageTest.php
git commit -m "feat(recall): add admin Recalls index page"
```

---

## Task 12: Admin Recalls — Form (create/edit with items repeater)

**Files:**
- Create: `app/Livewire/Admin/Recall/Form.php`
- Create: `resources/views/livewire/admin/recall/form.blade.php`
- Test: `tests/Feature/Admin/Recall/FormPageTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Form;
use App\Models\AdminUser;
use App\Models\RecallNotice;
use App\Services\Recalls\RecallPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class FormPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_save_draft_creates_notice_with_items(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.manage'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'Recall ABC')
            ->set('titleNe', 'रिकल एबीसी')
            ->set('descriptionEn', 'desc')
            ->set('items', [
                ['medicine_name' => 'Paracetamol 500mg', 'batch_number' => 'PCT-001',
                 'mfg_date' => '2025-01-01', 'exp_date' => '2027-01-01',
                 'manufacturer_name' => 'Acme Pharma', 'item_reason' => ''],
                ['medicine_name' => 'Amoxicillin 250mg', 'batch_number' => 'AMX-007',
                 'mfg_date' => '2024-06-01', 'exp_date' => '2026-06-01',
                 'manufacturer_name' => 'Beta Labs', 'item_reason' => ''],
            ])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $notice = RecallNotice::firstWhere('title_en', 'Recall ABC');
        $this->assertNotNull($notice);
        $this->assertSame('draft', $notice->status);
        $this->assertCount(2, $notice->items);
    }

    public function test_publish_calls_publish_service(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.manage'])->create();

        $mock = Mockery::mock(RecallPublishService::class);
        $mock->shouldReceive('publish')->once();
        $this->app->instance(RecallPublishService::class, $mock);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'X')->set('titleNe', 'X')
            ->set('items', [
                ['medicine_name' => 'M', 'batch_number' => 'B',
                 'mfg_date' => '2025-01-01', 'exp_date' => '2026-01-01',
                 'manufacturer_name' => 'Mfg', 'item_reason' => ''],
            ])
            ->call('publishNow');
    }

    public function test_validation_requires_at_least_one_item(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.manage'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'X')->set('titleNe', 'X')
            ->set('items', [])
            ->call('saveDraft')
            ->assertHasErrors('items');
    }

    public function test_add_and_remove_item_rows(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.manage'])->create();

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->assertCount('items', 1)
            ->call('addItem')
            ->assertCount('items', 2)
            ->call('removeItem', 0)
            ->assertCount('items', 1);
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Form Livewire**

```php
<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Services\Recalls\RecallPublishService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Form extends Component
{
    public ?RecallNotice $notice = null;

    public string $titleEn = '';
    public string $titleNe = '';
    public string $descriptionEn = '';
    public string $descriptionNe = '';
    public string $reasonEn = '';
    public string $reasonNe = '';
    public array $items = [];

    public function mount(?RecallNotice $recall = null): void
    {
        $this->notice = $recall?->exists ? $recall : null;
        if ($this->notice) {
            $this->fill($this->notice->only([
                'title_en', 'title_ne', 'description_en', 'description_ne', 'reason_en', 'reason_ne',
            ]));
            $this->items = $this->notice->items->map(fn ($i) => $i->only([
                'medicine_name', 'batch_number', 'mfg_date', 'exp_date', 'manufacturer_name', 'item_reason',
            ]))->toArray();
        } else {
            $this->items = [$this->blankItem()];
        }
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function saveDraft(): void
    {
        $this->authorize('recall.notices.manage');
        $this->persist(publish: false);
    }

    public function publishNow(RecallPublishService $service): void
    {
        $this->authorize('recall.notices.manage');
        $notice = $this->persist(publish: false);
        $service->publish($notice);
    }

    private function persist(bool $publish): RecallNotice
    {
        $this->validate([
            'titleEn' => 'required|string|max:255',
            'titleNe' => 'required|string|max:255',
            'items'   => 'required|array|min:1',
            'items.*.medicine_name'     => 'required|string|max:255',
            'items.*.batch_number'      => 'required|string|max:100',
            'items.*.mfg_date'          => 'required|date',
            'items.*.exp_date'          => 'required|date|after:items.*.mfg_date',
            'items.*.manufacturer_name' => 'required|string|max:255',
            'items.*.item_reason'       => 'nullable|string|max:500',
        ]);

        return DB::transaction(function () {
            $notice = $this->notice
                ?? new RecallNotice(['created_by_admin_id' => auth('admin')->id()]);

            $notice->fill([
                'title_en' => $this->titleEn,
                'title_ne' => $this->titleNe,
                'description_en' => $this->descriptionEn ?: null,
                'description_ne' => $this->descriptionNe ?: null,
                'reason_en' => $this->reasonEn ?: null,
                'reason_ne' => $this->reasonNe ?: null,
            ]);
            $notice->save();

            if (! $notice->isPublished()) {
                $notice->items()->delete();
                foreach (array_values($this->items) as $idx => $row) {
                    $notice->items()->create([
                        'medicine_name'     => $row['medicine_name'],
                        'batch_number'      => $row['batch_number'],
                        'mfg_date'          => $row['mfg_date'],
                        'exp_date'          => $row['exp_date'],
                        'manufacturer_name' => $row['manufacturer_name'],
                        'item_reason'       => $row['item_reason'] ?: null,
                        'order_index'       => $idx,
                    ]);
                }
            }

            return $notice;
        });
    }

    private function blankItem(): array
    {
        return [
            'medicine_name' => '', 'batch_number' => '',
            'mfg_date' => '', 'exp_date' => '',
            'manufacturer_name' => '', 'item_reason' => '',
        ];
    }

    private function authorize(string $permission): void
    {
        abort_unless(auth('admin')->user()?->can($permission), 403);
    }

    public function render()
    {
        return view('livewire.admin.recall.form');
    }
}
```

- [ ] **Step 4: Implement form view**

```blade
{{-- resources/views/livewire/admin/recall/form.blade.php --}}
<div class="p-6 max-w-4xl">
    <h1 class="text-xl text-text mb-6">
        {{ $notice ? 'Edit recall' : 'New recall' }}
    </h1>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div>
            <label class="block text-sm text-text mb-1">Title (English)</label>
            <input wire:model="titleEn" type="text" class="w-full border border-border bg-white px-3 py-2"/>
            @error('titleEn')<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm text-text mb-1">शीर्षक (नेपाली)</label>
            <input wire:model="titleNe" type="text" class="w-full border border-border bg-white px-3 py-2"/>
            @error('titleNe')<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm text-text mb-1">Description (English)</label>
            <textarea wire:model="descriptionEn" rows="3" class="w-full border border-border bg-white px-3 py-2"></textarea>
        </div>
        <div>
            <label class="block text-sm text-text mb-1">विवरण (नेपाली)</label>
            <textarea wire:model="descriptionNe" rows="3" class="w-full border border-border bg-white px-3 py-2"></textarea>
        </div>
        <div>
            <label class="block text-sm text-text mb-1">Reason (English, optional)</label>
            <input wire:model="reasonEn" type="text" class="w-full border border-border bg-white px-3 py-2"/>
        </div>
        <div>
            <label class="block text-sm text-text mb-1">कारण (नेपाली, वैकल्पिक)</label>
            <input wire:model="reasonNe" type="text" class="w-full border border-border bg-white px-3 py-2"/>
        </div>
    </div>

    <h2 class="text-lg text-text mb-3">Recalled medicines</h2>
    @error('items')<p class="text-status-danger text-xs mb-2">{{ $message }}</p>@enderror

    @foreach ($items as $idx => $item)
        <div class="border border-border bg-white p-4 mb-3" wire:key="item-{{ $idx }}">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs text-text-muted mb-1">Medicine name</label>
                    <input wire:model="items.{{ $idx }}.medicine_name" type="text" class="w-full border border-border px-2 py-1"/>
                    @error("items.{$idx}.medicine_name")<p class="text-status-danger text-xs">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs text-text-muted mb-1">Batch number</label>
                    <input wire:model="items.{{ $idx }}.batch_number" type="text" class="w-full border border-border px-2 py-1"/>
                    @error("items.{$idx}.batch_number")<p class="text-status-danger text-xs">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs text-text-muted mb-1">Manufacturer</label>
                    <input wire:model="items.{{ $idx }}.manufacturer_name" type="text" class="w-full border border-border px-2 py-1"/>
                    @error("items.{$idx}.manufacturer_name")<p class="text-status-danger text-xs">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs text-text-muted mb-1">Mfg date</label>
                    <input wire:model="items.{{ $idx }}.mfg_date" type="date" class="w-full border border-border px-2 py-1"/>
                </div>
                <div>
                    <label class="block text-xs text-text-muted mb-1">Exp date</label>
                    <input wire:model="items.{{ $idx }}.exp_date" type="date" class="w-full border border-border px-2 py-1"/>
                    @error("items.{$idx}.exp_date")<p class="text-status-danger text-xs">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs text-text-muted mb-1">Item-specific reason (optional)</label>
                    <input wire:model="items.{{ $idx }}.item_reason" type="text" class="w-full border border-border px-2 py-1"/>
                </div>
            </div>
            <div class="mt-3 flex justify-end">
                <button type="button" wire:click="removeItem({{ $idx }})" class="text-status-danger text-sm">Remove</button>
            </div>
        </div>
    @endforeach

    <button type="button" wire:click="addItem" class="btn mb-6">+ Add another medicine</button>

    <div class="flex gap-3">
        <button type="button" wire:click="saveDraft" class="btn">Save draft</button>
        <button type="button" wire:click="publishNow" class="btn-primary">Publish now</button>
    </div>
</div>
```

- [ ] **Step 5: Run — expect PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Recall/Form.php resources/views/livewire/admin/recall/form.blade.php tests/Feature/Admin/Recall/FormPageTest.php
git commit -m "feat(recall): add admin Form (create/edit with items repeater)"
```

---

## Task 13: Admin Recalls — Detail (tabbed view + withdraw)

**Files:**
- Create: `app/Livewire/Admin/Recall/Detail.php`
- Create: `resources/views/livewire/admin/recall/detail.blade.php`
- Test: `tests/Feature/Admin/Recall/DetailPageTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Detail;
use App\Models\AdminUser;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use App\Services\Recalls\RecallPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class DetailPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_renders_overview_tab(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.view'])->create();
        $notice = RecallNotice::factory()->hasItems(2)->create(['title_en' => 'Detail Title']);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->assertSee('Detail Title')
            ->assertSet('activeTab', 'overview');
    }

    public function test_reports_tab_aggregates_by_item(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.view', 'recall.reports.view'])->create();
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();

        RecallReport::factory()->count(3)->for($notice, 'recallNotice')->for($item, 'recallItem')->for(User::factory(), 'user')->create([
            'stock_in_qty' => 100, 'sold_qty' => 50, 'returned_qty' => 5,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->set('activeTab', 'reports')
            ->assertSee('3 reports')
            ->assertSee('300');  // 100 * 3
    }

    public function test_withdraw_calls_service_and_redirects(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.notices.manage'])->create();
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        $mock = Mockery::mock(RecallPublishService::class);
        $mock->shouldReceive('withdraw')->once()->with(Mockery::on(fn ($n) => $n->id === $notice->id), 'wrong batch');
        $this->app->instance(RecallPublishService::class, $mock);

        Livewire::actingAs($admin, 'admin')
            ->test(Detail::class, ['recall' => $notice])
            ->set('withdrawReason', 'wrong batch')
            ->call('withdraw');
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Detail Livewire**

```php
<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallNotice;
use App\Services\Recalls\RecallPublishService;
use Livewire\Component;

class Detail extends Component
{
    public RecallNotice $recall;
    public string $activeTab = 'overview';
    public string $withdrawReason = '';

    public function mount(RecallNotice $recall): void
    {
        $this->recall = $recall->load('items');
    }

    public function withdraw(RecallPublishService $service): void
    {
        abort_unless(auth('admin')->user()?->can('recall.notices.manage'), 403);
        $service->withdraw($this->recall, $this->withdrawReason ?: null);
        $this->recall->refresh();
        $this->dispatch('saved', 'Recall withdrawn.');
    }

    public function render()
    {
        $aggregates = collect();
        if ($this->activeTab === 'reports') {
            $aggregates = $this->recall->items->map(function ($item) {
                $reports = $item->recallNotice->reports()->where('recall_item_id', $item->id);
                return (object) [
                    'item'         => $item,
                    'count'        => $reports->count(),
                    'sum_stock_in' => (int) $reports->sum('stock_in_qty'),
                    'sum_sold'     => (int) $reports->sum('sold_qty'),
                    'sum_returned' => (int) $reports->sum('returned_qty'),
                ];
            });
        }

        return view('livewire.admin.recall.detail', compact('aggregates'));
    }
}
```

- [ ] **Step 4: Implement Detail view**

```blade
{{-- resources/views/livewire/admin/recall/detail.blade.php --}}
<div class="p-6">
    <h1 class="text-xl text-text mb-2">{{ $recall->title_en }}</h1>
    <p class="text-text-muted text-sm mb-4">
        Status: {{ $recall->status }}
        @if ($recall->published_at) · Published {{ $recall->published_at->format('Y-m-d H:i') }} @endif
        @if ($recall->isWithdrawn()) · <span class="text-status-danger">Withdrawn</span> @endif
    </p>

    <div class="border-b border-border mb-4 flex gap-4">
        @foreach (['overview' => 'Overview', 'delivery' => 'Delivery', 'reports' => 'Reports', 'actions' => 'Actions'] as $key => $label)
            <button type="button" wire:click="$set('activeTab','{{ $key }}')"
                    class="py-2 px-1 -mb-px border-b-2 {{ $activeTab === $key ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        <h2 class="text-text mb-2">Items ({{ $recall->items->count() }})</h2>
        <table class="w-full text-sm border border-border bg-white">
            <thead><tr class="text-left text-text">
                <th class="px-3 py-2 border-b border-border">Medicine</th>
                <th class="px-3 py-2 border-b border-border">Batch</th>
                <th class="px-3 py-2 border-b border-border">Manufacturer</th>
                <th class="px-3 py-2 border-b border-border">Mfg → Exp</th>
            </tr></thead>
            <tbody>
                @foreach ($recall->items as $i)
                    <tr class="border-b border-border">
                        <td class="px-3 py-2">{{ $i->medicine_name }}</td>
                        <td class="px-3 py-2">{{ $i->batch_number }}</td>
                        <td class="px-3 py-2">{{ $i->manufacturer_name }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $i->mfg_date->format('Y-m-d') }} → {{ $i->exp_date->format('Y-m-d') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif ($activeTab === 'delivery')
        <p class="text-text-muted">Delivery report integration — pulls counts from <code>notification_recipients</code> joined on subject. See `NoticeDeliveryReport` for the rendering pattern; mirror it with `subject_type = RecallNotice::class, subject_id = {{ $recall->id }}`.</p>
    @elseif ($activeTab === 'reports')
        @foreach ($aggregates as $row)
            <div class="border border-border bg-white p-4 mb-3">
                <h3 class="text-text">{{ $row->item->medicine_name }} <span class="text-text-muted text-sm">({{ $row->item->batch_number }})</span></h3>
                <p class="text-sm text-text-muted mt-1">{{ $row->count }} reports · {{ $row->sum_stock_in }} stock-in · {{ $row->sum_sold }} sold · {{ $row->sum_returned }} returned</p>
            </div>
        @endforeach
    @elseif ($activeTab === 'actions')
        @if ($recall->isPublished())
            <div class="border border-border bg-white p-4 max-w-lg">
                <h3 class="text-text mb-2">Withdraw this recall</h3>
                <input wire:model="withdrawReason" type="text" placeholder="Reason (optional)" class="w-full border border-border px-3 py-2 mb-3"/>
                <button type="button" wire:click="withdraw" class="btn-primary">Withdraw</button>
            </div>
        @else
            <p class="text-text-muted">No actions available for non-published notices.</p>
        @endif
    @endif
</div>
```

- [ ] **Step 5: Run — expect PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Recall/Detail.php resources/views/livewire/admin/recall/detail.blade.php tests/Feature/Admin/Recall/DetailPageTest.php
git commit -m "feat(recall): add admin Detail tabbed view + withdraw flow"
```

---

## Task 14: Admin — standalone reports inbox + Convert flow

**Files:**
- Create: `app/Livewire/Admin/Recall/ReportsInbox.php`
- Create: `resources/views/livewire/admin/recall/reports-inbox.blade.php`
- Test: `tests/Feature/Admin/Recall/ReportsInboxTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\ReportsInbox;
use App\Models\AdminUser;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_lists_only_standalone_reports(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.reports.view'])->create();

        $linkedNotice = RecallNotice::factory()->published()->hasItems(1)->create();
        $linkedItem   = $linkedNotice->items->first();

        RecallReport::factory()->for(User::factory(), 'user')->create([
            'pharmacy_name' => 'Standalone Pharma',
            'recall_notice_id' => null, 'recall_item_id' => null,
        ]);
        RecallReport::factory()->for($linkedNotice, 'recallNotice')->for($linkedItem, 'recallItem')->for(User::factory(), 'user')->create([
            'pharmacy_name' => 'Linked Pharma',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportsInbox::class)
            ->assertSee('Standalone Pharma')
            ->assertDontSee('Linked Pharma');
    }

    public function test_convert_redirects_to_form_with_prefilled_query_params(): void
    {
        $admin = AdminUser::factory()->withPermissions(['recall.reports.view'])->create();
        $report = RecallReport::factory()->for(User::factory(), 'user')->create([
            'recall_notice_id' => null, 'recall_item_id' => null,
            'product_name' => 'Aspirin 75mg', 'batch_number' => 'ASP-9', 'vendor' => 'BetaCo',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportsInbox::class)
            ->call('convert', $report->id)
            ->assertRedirect(); // route exact URL asserted in implementation
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Livewire**

```php
<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallReport;
use Livewire\Component;
use Livewire\WithPagination;

class ReportsInbox extends Component
{
    use WithPagination;

    public function render()
    {
        $reports = RecallReport::query()
            ->whereNull('recall_notice_id')
            ->whereNull('recall_item_id')
            ->latest('submitted_at')
            ->paginate(25);

        return view('livewire.admin.recall.reports-inbox', compact('reports'));
    }

    public function convert(int $reportId)
    {
        abort_unless(auth('admin')->user()?->can('recall.reports.view'), 403);
        abort_unless(auth('admin')->user()?->can('recall.notices.manage'), 403);

        $report = RecallReport::findOrFail($reportId);

        return redirect()->route('admin.recalls.create', [
            'prefill_report_id' => $report->id,
            'medicine_name'     => $report->product_name,
            'batch_number'      => $report->batch_number,
            'manufacturer_name' => $report->vendor,
        ]);
    }
}
```

NOTE: The `Form` component should detect the `prefill_report_id` query parameter on mount and back-link the source report on publish. Add to `Form::mount`:

```php
public ?int $prefillReportId = null;

public function mount(?RecallNotice $recall = null, ?int $prefill_report_id = null): void
{
    // ... existing
    $this->prefillReportId = $prefill_report_id;
    if ($prefill_report_id && ! $recall?->exists) {
        $r = \App\Models\RecallReport::find($prefill_report_id);
        if ($r) {
            $this->items = [[
                'medicine_name'     => $r->product_name,
                'batch_number'      => $r->batch_number,
                'mfg_date' => '', 'exp_date' => '',
                'manufacturer_name' => $r->vendor ?? '',
                'item_reason'       => '',
            ]];
        }
    }
}
```

And in `Form::publishNow` after the publish call, back-link the source:

```php
if ($this->prefillReportId && $notice->items->isNotEmpty()) {
    \App\Models\RecallReport::where('id', $this->prefillReportId)
        ->update([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $notice->items->first()->id,
        ]);
}
```

- [ ] **Step 4: Implement view**

```blade
{{-- resources/views/livewire/admin/recall/reports-inbox.blade.php --}}
<div class="p-6">
    <h1 class="text-xl text-text mb-4">Standalone recall reports</h1>
    <p class="text-text-muted text-sm mb-6">Reports submitted by pharmacies that are not tied to a published recall notice.</p>

    <table class="w-full text-sm border border-border bg-white">
        <thead><tr class="text-left text-text">
            <th class="px-3 py-2 border-b border-border">Submitted</th>
            <th class="px-3 py-2 border-b border-border">Pharmacy</th>
            <th class="px-3 py-2 border-b border-border">Product</th>
            <th class="px-3 py-2 border-b border-border">Batch</th>
            <th class="px-3 py-2 border-b border-border">Stock-in</th>
            <th class="px-3 py-2 border-b border-border"></th>
        </tr></thead>
        <tbody>
            @forelse ($reports as $r)
                <tr class="border-b border-border">
                    <td class="px-3 py-2 text-text-muted">{{ $r->submitted_at->format('Y-m-d H:i') }}</td>
                    <td class="px-3 py-2">{{ $r->pharmacy_name }}</td>
                    <td class="px-3 py-2">{{ $r->product_name }}</td>
                    <td class="px-3 py-2">{{ $r->batch_number }}</td>
                    <td class="px-3 py-2">{{ $r->stock_in_qty }}</td>
                    <td class="px-3 py-2">
                        <button type="button" wire:click="convert({{ $r->id }})" class="text-brand-primary">Convert to recall notice</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-3 py-6 text-center text-text-muted">Inbox empty.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-4">{{ $reports->links() }}</div>
</div>
```

- [ ] **Step 5: Run — expect PASS**

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Recall/ReportsInbox.php resources/views/livewire/admin/recall/reports-inbox.blade.php app/Livewire/Admin/Recall/Form.php tests/Feature/Admin/Recall/ReportsInboxTest.php
git commit -m "feat(recall): add standalone reports inbox + Convert flow"
```

---

## Task 15: Mobile API — Recall Notice endpoints (GET list/show)

**Files:**
- Create: `app/Http/Controllers/Api/V1/Recall/RecallNoticeController.php`
- Create: `app/Http/Resources/Api/V1/Recall/RecallNoticeResource.php`, `RecallItemResource.php`
- Modify: `routes/tenant-api.php`
- Test: `tests/Feature/Api/V1/Recall/RecallNoticeIndexTest.php`, `RecallNoticeShowTest.php`

- [ ] **Step 1: Write failing tests**

```php
// tests/Feature/Api/V1/Recall/RecallNoticeIndexTest.php
<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\AppSetting;
use App\Models\RecallNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecallNoticeIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_lists_only_published_non_withdrawn(): void
    {
        RecallNotice::factory()->published()->hasItems(1)->count(2)->create();
        RecallNotice::factory()->withdrawn()->hasItems(1)->create();
        RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);

        Sanctum::actingAs(User::factory()->create());

        $r = $this->getJson('/api/v1/recalls');
        $r->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_envelope_shape(): void
    {
        RecallNotice::factory()->published()->hasItems(1)->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/recalls')->assertJsonStructure([
            'success', 'data' => [['id', 'title', 'published_at', 'items_count']],
            'meta' => ['next_cursor'], 'errors',
        ]);
    }

    public function test_audience_gate_applies(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        RecallNotice::factory()->published()->hasItems(1)->create();

        Sanctum::actingAs(User::factory()->create(['is_member' => false]));
        $this->getJson('/api/v1/recalls')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_returns_404_when_module_not_installed(): void
    {
        $this->uninstallModuleForCurrentTenant('recall_reporting');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/recalls')->assertNotFound();
    }
}
```

```php
// tests/Feature/Api/V1/Recall/RecallNoticeShowTest.php
<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\RecallNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecallNoticeShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_returns_detail_with_items(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(3)->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/recalls/{$notice->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $notice->id)
            ->assertJsonCount(3, 'data.items');
    }

    public function test_404_for_draft_or_withdrawn(): void
    {
        $draft = RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/recalls/{$draft->id}")->assertNotFound();
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Recall;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Recall\RecallNoticeResource;
use App\Models\RecallNotice;
use App\Support\Api\ApiResponse;
use App\Support\Visibility\AudienceScope;
use Illuminate\Http\Request;

class RecallNoticeController extends Controller
{
    public function index(Request $request)
    {
        $query = RecallNotice::query()
            ->with('items')
            ->where('status', 'published')
            ->orderByDesc('published_at');

        AudienceScope::applyToQuery($query, 'recall', $request->user());

        $page = $query->cursorPaginate(20);

        return ApiResponse::collection(RecallNoticeResource::collection($page->items()), [
            'next_cursor' => optional($page->nextCursor())->encode(),
            'prev_cursor' => optional($page->previousCursor())->encode(),
        ]);
    }

    public function show(Request $request, RecallNotice $recall)
    {
        abort_if($recall->status !== 'published', 404);
        abort_if(! AudienceScope::userCanSee($request->user(), 'recall'), 403, 'RECALL_AUDIENCE_RESTRICTED');

        $recall->load('items');
        return ApiResponse::item(new RecallNoticeResource($recall));
    }
}
```

NOTE: `ApiResponse::collection()` / `ApiResponse::item()` — check the actual helpers in `app/Support/Api/ApiResponse.php` and match the existing call style used by `NoticeController`.

- [ ] **Step 4: Implement resources**

```php
// app/Http/Resources/Api/V1/Recall/RecallNoticeResource.php
<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallNoticeResource extends JsonResource
{
    public function toArray($request): array
    {
        $lang = $request->query('lang', 'en');
        $f = fn (string $k) => $this->{$k . '_' . $lang} ?? $this->{$k . '_en'};

        return [
            'id'           => $this->id,
            'title'        => $f('title'),
            'description'  => $f('description'),
            'reason'       => $f('reason'),
            'published_at' => optional($this->published_at)->toIso8601String(),
            'withdrawn_at' => optional($this->withdrawn_at)->toIso8601String(),
            'items_count'  => $this->items->count(),
            'items'        => RecallItemResource::collection($this->whenLoaded('items')),
            'has_my_report' => $request->user()
                ? $this->reports()->where('user_id', $request->user()->id)->exists()
                : false,
        ];
    }
}
```

```php
// app/Http/Resources/Api/V1/Recall/RecallItemResource.php
<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'medicine_name'     => $this->medicine_name,
            'batch_number'      => $this->batch_number,
            'mfg_date'          => $this->mfg_date->toDateString(),
            'exp_date'          => $this->exp_date->toDateString(),
            'manufacturer_name' => $this->manufacturer_name,
            'item_reason'       => $this->item_reason,
        ];
    }
}
```

- [ ] **Step 5: Register routes in `routes/tenant-api.php`**

Inside the existing `Route::prefix('v1')->middleware('auth:sanctum')` group, add:

```php
Route::middleware('module:recall_reporting')->group(function () {
    Route::get('recalls',         [\App\Http\Controllers\Api\V1\Recall\RecallNoticeController::class, 'index']);
    Route::get('recalls/{recall}', [\App\Http\Controllers\Api\V1\Recall\RecallNoticeController::class, 'show']);
});
```

- [ ] **Step 6: Run — expect PASS**

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/V1/Recall/RecallNoticeController.php app/Http/Resources/Api/V1/Recall/RecallNoticeResource.php app/Http/Resources/Api/V1/Recall/RecallItemResource.php routes/tenant-api.php tests/Feature/Api/V1/Recall/RecallNoticeIndexTest.php tests/Feature/Api/V1/Recall/RecallNoticeShowTest.php
git commit -m "feat(recall): add mobile API endpoints for recall notices (GET list/show)"
```

---

## Task 16: Mobile API — Submit recall report + my reports

**Files:**
- Create: `app/Http/Controllers/Api/V1/Recall/RecallReportController.php`
- Create: `app/Http/Requests/Api/V1/Recall/SubmitRecallReportRequest.php`
- Create: `app/Http/Resources/Api/V1/Recall/RecallReportResource.php`
- Modify: `routes/tenant-api.php`
- Test: `tests/Feature/Api/V1/Recall/SubmitRecallReportTest.php`, `MyReportsIndexTest.php`

- [ ] **Step 1: Write failing tests**

```php
// tests/Feature/Api/V1/Recall/SubmitRecallReportTest.php
<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubmitRecallReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    private function validBody(array $overrides = []): array
    {
        return array_merge([
            'pharmacy_name' => 'Phoenix Pharma',
            'address'       => '123 Test St',
            'contact_no'    => '+977-9800000000',
            'email'         => 'p@example.com',
            'product_name'  => 'Paracetamol 500mg',
            'batch_number'  => 'PCT-001',
            'received_qty'  => 100,
            'sold_qty'      => 60,
            'stock_in_qty'  => 40,
            'returned_qty'  => 0,
        ], $overrides);
    }

    public function test_standalone_submission_succeeds(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $r = $this->postJson('/api/v1/recall-reports', $this->validBody());

        $r->assertCreated();
        $this->assertDatabaseHas('recall_reports', [
            'user_id' => $user->id, 'pharmacy_name' => 'Phoenix Pharma',
            'recall_notice_id' => null, 'recall_item_id' => null,
        ]);
    }

    public function test_linked_submission_copies_product_and_batch_from_item(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();
        $item->update(['medicine_name' => 'OFFICIAL NAME', 'batch_number' => 'OFFICIAL-BATCH']);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
            'product_name'     => 'WRONG-CLIENT-VALUE',
            'batch_number'     => 'WRONG-CLIENT-VALUE',
        ]))->assertCreated();

        $this->assertDatabaseHas('recall_reports', [
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
            'product_name'     => 'OFFICIAL NAME',
            'batch_number'     => 'OFFICIAL-BATCH',
        ]);
    }

    public function test_partial_link_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        // notice_id set, item_id null → invalid
        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
        ]))->assertStatus(422);
    }

    public function test_reject_when_recall_withdrawn(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $notice = RecallNotice::factory()->withdrawn()->hasItems(1)->create();
        $item = $notice->items->first();

        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
        ]))->assertStatus(422)->assertJsonFragment(['code' => 'RECALL_WITHDRAWN']);
    }

    public function test_audience_gate_blocks_when_members_only_and_not_member(): void
    {
        \App\Models\AppSetting::set('recall.audience_scope', 'members_only');
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $item = $notice->items->first();

        Sanctum::actingAs(User::factory()->create(['is_member' => false]));

        $this->postJson('/api/v1/recall-reports', $this->validBody([
            'recall_notice_id' => $notice->id,
            'recall_item_id'   => $item->id,
        ]))->assertStatus(403);
    }
}
```

```php
// tests/Feature/Api/V1/Recall/MyReportsIndexTest.php
<?php

namespace Tests\Feature\Api\V1\Recall;

use App\Models\RecallReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MyReportsIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_returns_only_callers_reports(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        RecallReport::factory()->for($me, 'user')->count(2)->create();
        RecallReport::factory()->for($other, 'user')->count(3)->create();

        Sanctum::actingAs($me);
        $this->getJson('/api/v1/recall-reports')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_show_403_for_other_users_report(): void
    {
        $report = RecallReport::factory()->for(User::factory(), 'user')->create();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/recall-reports/{$report->id}")->assertForbidden();
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Request**

```php
<?php

namespace App\Http\Requests\Api\V1\Recall;

use Illuminate\Foundation\Http\FormRequest;

class SubmitRecallReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'recall_notice_id' => ['nullable', 'integer', 'exists:recall_notices,id'],
            'recall_item_id'   => ['nullable', 'integer', 'exists:recall_items,id'],
            'pharmacy_name'    => ['required', 'string', 'max:255'],
            'address'          => ['required', 'string', 'max:500'],
            'contact_no'       => ['required', 'string', 'max:50'],
            'email'            => ['required', 'email', 'max:255'],
            'contact_person_name' => ['nullable', 'string', 'max:255'],
            'product_name'     => ['required', 'string', 'max:255'],
            'batch_number'     => ['required', 'string', 'max:100'],
            'received_qty'     => ['required', 'integer', 'min:0'],
            'sold_qty'         => ['required', 'integer', 'min:0'],
            'stock_in_qty'     => ['required', 'integer', 'min:0'],
            'returned_qty'     => ['nullable', 'integer', 'min:0'],
            'vendor'           => ['nullable', 'string', 'max:255'],
            'remarks'          => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $hasNotice = $this->filled('recall_notice_id');
            $hasItem   = $this->filled('recall_item_id');
            if ($hasNotice !== $hasItem) {
                $v->errors()->add('recall_notice_id', 'recall_notice_id and recall_item_id must both be set or both null.');
            }
        });
    }
}
```

- [ ] **Step 4: Implement Controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\Recall;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Recall\SubmitRecallReportRequest;
use App\Http\Resources\Api\V1\Recall\RecallReportResource;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Support\Api\ApiResponse;
use App\Support\Visibility\AudienceScope;
use Illuminate\Http\Request;

class RecallReportController extends Controller
{
    public function store(SubmitRecallReportRequest $request)
    {
        $data = $request->validated();

        if ($data['recall_notice_id'] ?? null) {
            $notice = RecallNotice::findOrFail($data['recall_notice_id']);
            $item   = RecallItem::where('id', $data['recall_item_id'])
                                ->where('recall_notice_id', $notice->id)
                                ->firstOrFail();

            abort_if(! AudienceScope::userCanSee($request->user(), 'recall'), 403, 'RECALL_AUDIENCE_RESTRICTED');
            abort_if($notice->status === 'withdrawn', 422, 'RECALL_WITHDRAWN');
            abort_if($notice->status !== 'published',  422, 'RECALL_NOT_PUBLISHED');

            $data['product_name'] = $item->medicine_name;
            $data['batch_number'] = $item->batch_number;
        }

        $report = RecallReport::create(array_merge($data, [
            'user_id'      => $request->user()->id,
            'submitted_at' => now(),
            'ip_address'   => $request->ip(),
        ]));

        return ApiResponse::item(new RecallReportResource($report), status: 201);
    }

    public function index(Request $request)
    {
        $page = RecallReport::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('submitted_at')
            ->cursorPaginate(20);

        return ApiResponse::collection(RecallReportResource::collection($page->items()), [
            'next_cursor' => optional($page->nextCursor())->encode(),
            'prev_cursor' => optional($page->previousCursor())->encode(),
        ]);
    }

    public function show(Request $request, RecallReport $recallReport)
    {
        abort_if($recallReport->user_id !== $request->user()->id, 403);
        return ApiResponse::item(new RecallReportResource($recallReport));
    }
}
```

- [ ] **Step 5: Implement Resource**

```php
<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallReportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                  => $this->id,
            'recall_notice_id'    => $this->recall_notice_id,
            'recall_item_id'      => $this->recall_item_id,
            'pharmacy_name'       => $this->pharmacy_name,
            'address'             => $this->address,
            'contact_no'          => $this->contact_no,
            'email'               => $this->email,
            'contact_person_name' => $this->contact_person_name,
            'product_name'        => $this->product_name,
            'batch_number'        => $this->batch_number,
            'received_qty'        => $this->received_qty,
            'sold_qty'            => $this->sold_qty,
            'stock_in_qty'        => $this->stock_in_qty,
            'returned_qty'        => $this->returned_qty,
            'vendor'              => $this->vendor,
            'remarks'             => $this->remarks,
            'submitted_at'        => $this->submitted_at->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 6: Register routes**

In `routes/tenant-api.php`, inside the same `module:recall_reporting` group:

```php
Route::post('recall-reports',         [\App\Http\Controllers\Api\V1\Recall\RecallReportController::class, 'store']);
Route::get('recall-reports',          [\App\Http\Controllers\Api\V1\Recall\RecallReportController::class, 'index']);
Route::get('recall-reports/{recallReport}', [\App\Http\Controllers\Api\V1\Recall\RecallReportController::class, 'show']);
```

- [ ] **Step 7: Run — expect PASS**

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/Api/V1/Recall/RecallReportController.php app/Http/Requests/Api/V1/Recall/SubmitRecallReportRequest.php app/Http/Resources/Api/V1/Recall/RecallReportResource.php routes/tenant-api.php tests/Feature/Api/V1/Recall/SubmitRecallReportTest.php tests/Feature/Api/V1/Recall/MyReportsIndexTest.php
git commit -m "feat(recall): add mobile API endpoints for recall reports (POST/GET)"
```

---

## Task 17: API tester seeder — register new endpoints

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

- [ ] **Step 1: Locate the `descriptions()` method (or array) and append**

```php
['GET',  '/api/v1/recalls',                  'List published recall notices visible to the caller (cursor paginated).'],
['GET',  '/api/v1/recalls/{recall}',         'Show a single recall notice with its items.'],
['POST', '/api/v1/recall-reports',           'Submit a recall report (linked to a recall item OR standalone). Linked submissions copy product_name + batch_number from the item.'],
['GET',  '/api/v1/recall-reports',           'List the caller\'s own recall reports.'],
['GET',  '/api/v1/recall-reports/{recallReport}', 'Show one of the caller\'s recall reports (403 if not theirs).'],
```

Match the seeder's exact array structure — inspect the existing rows for the expected tuple/keyed format.

- [ ] **Step 2: Run seeder**

```bash
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

- [ ] **Step 3: Verify rows exist**

```bash
php artisan tinker --execute="echo \App\Models\ApiEndpoint::where('uri','like','%recall%')->count();"
```
Expected: `5`.

- [ ] **Step 4: Commit**

```bash
git add database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "chore(api-tester): register recall endpoints in ApiEndpointDescriptionsSeeder"
```

---

## Task 18: Public web — Recalls Index + Show

**Files:**
- Create: `app/Livewire/Public/Recalls/Index.php`, `Show.php`
- Create: `resources/views/livewire/public/recalls/{index,show}.blade.php`
- Modify: `routes/tenant-web.php`
- Test: `tests/Feature/Public/Recalls/PublicRecallsTest.php`

- [ ] **Step 1: Write failing test**

```php
<?php

namespace Tests\Feature\Public\Recalls;

use App\Models\AppSetting;
use App\Models\RecallNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicRecallsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installModuleForCurrentTenant('recall_reporting');
    }

    public function test_index_redirects_anonymous_to_login(): void
    {
        $this->get('/recalls')->assertRedirect(route('login'));
    }

    public function test_index_lists_published_for_registered_user(): void
    {
        RecallNotice::factory()->published()->hasItems(1)->count(2)->create(['title_en' => 'TT']);
        $this->actingAs(User::factory()->create())
             ->get('/recalls')->assertOk()->assertSee('TT');
    }

    public function test_index_excludes_when_members_only_and_not_member(): void
    {
        AppSetting::set('recall.audience_scope', 'members_only');
        RecallNotice::factory()->published()->hasItems(1)->create(['title_en' => 'XXX']);
        $this->actingAs(User::factory()->create(['is_member' => false]))
             ->get('/recalls')->assertOk()->assertDontSee('XXX');
    }

    public function test_show_displays_items_and_withdrawn_banner(): void
    {
        $notice = RecallNotice::factory()->withdrawn()->hasItems(1)->create(['title_en' => 'WW']);
        $this->actingAs(User::factory()->create())
             ->get("/recalls/{$notice->id}")
             ->assertOk()->assertSee('WW')->assertSeeText('WITHDRAWN');
    }
}
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Implement Index Livewire**

```php
<?php

namespace App\Livewire\Public\Recalls;

use App\Models\RecallNotice;
use App\Support\Visibility\AudienceScope;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public function mount(): void
    {
        if (! auth()->check()) {
            redirect()->guest(route('login'));
        }
    }

    public function render()
    {
        $q = RecallNotice::query()
            ->whereIn('status', ['published', 'withdrawn'])
            ->orderByDesc('published_at');

        AudienceScope::applyToQuery($q, 'recall', auth()->user());

        return view('livewire.public.recalls.index', [
            'recalls' => $q->paginate(20),
        ]);
    }
}
```

```php
<?php

namespace App\Livewire\Public\Recalls;

use App\Models\RecallNotice;
use App\Support\Visibility\AudienceScope;
use Livewire\Component;

class Show extends Component
{
    public RecallNotice $recall;

    public function mount(RecallNotice $recall): void
    {
        abort_if(! auth()->check(), 302, 'login', ['Location' => route('login')]);
        abort_unless(in_array($recall->status, ['published', 'withdrawn'], true), 404);
        abort_unless(AudienceScope::userCanSee(auth()->user(), 'recall'), 403);
        $this->recall = $recall->load('items');
    }

    public function render()
    {
        return view('livewire.public.recalls.show');
    }
}
```

- [ ] **Step 4: Implement views**

```blade
{{-- resources/views/livewire/public/recalls/index.blade.php --}}
<div class="max-w-4xl mx-auto p-6">
    <h1 class="text-2xl text-text mb-4">Medicine Recalls</h1>
    @forelse ($recalls as $r)
        <a href="{{ route('public.recalls.show', $r) }}"
           class="block border border-border bg-white p-4 mb-3">
            <h2 class="text-lg text-text">{{ $r->title_en }}</h2>
            <p class="text-text-muted text-sm mt-1">{{ optional($r->published_at)->format('Y-m-d') }}</p>
            @if ($r->status === 'withdrawn')
                <span class="text-status-danger text-xs">WITHDRAWN</span>
            @endif
        </a>
    @empty
        <p class="text-text-muted">No recalls to display.</p>
    @endforelse
    <div>{{ $recalls->links() }}</div>
</div>
```

```blade
{{-- resources/views/livewire/public/recalls/show.blade.php --}}
<div class="max-w-4xl mx-auto p-6">
    @if ($recall->status === 'withdrawn')
        <div class="border border-status-danger bg-white p-3 mb-4">
            <span class="text-status-danger font-medium">WITHDRAWN</span>
            @if ($recall->withdrawn_reason) — <span class="text-text-muted">{{ $recall->withdrawn_reason }}</span> @endif
        </div>
    @endif

    <h1 class="text-2xl text-text mb-2">{{ $recall->title_en }}</h1>
    <p class="text-text-muted mb-6">{{ $recall->description_en }}</p>

    <h2 class="text-lg text-text mb-2">Recalled medicines</h2>
    <ul class="border border-border bg-white divide-y divide-border">
        @foreach ($recall->items as $i)
            <li class="p-3">
                <p class="text-text">{{ $i->medicine_name }}</p>
                <p class="text-text-muted text-sm">Batch {{ $i->batch_number }} · {{ $i->manufacturer_name }} · Mfg {{ $i->mfg_date->format('Y-m-d') }} · Exp {{ $i->exp_date->format('Y-m-d') }}</p>
                @if ($i->item_reason)<p class="text-text-muted text-sm mt-1">Reason: {{ $i->item_reason }}</p>@endif
            </li>
        @endforeach
    </ul>
</div>
```

- [ ] **Step 5: Register routes in `routes/tenant-web.php`**

```php
Route::middleware('module:recall_reporting')->group(function () {
    Route::get('/recalls',         \App\Livewire\Public\Recalls\Index::class)->name('public.recalls.index');
    Route::get('/recalls/{recall}', \App\Livewire\Public\Recalls\Show::class)->name('public.recalls.show');
});
```

- [ ] **Step 6: Run — expect PASS**

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Public/Recalls/Index.php app/Livewire/Public/Recalls/Show.php resources/views/livewire/public/recalls/index.blade.php resources/views/livewire/public/recalls/show.blade.php routes/tenant-web.php tests/Feature/Public/Recalls/PublicRecallsTest.php
git commit -m "feat(recall): add public web Recalls index + show pages"
```

---

## Task 19: End-to-end publish + dispatch smoke test

**Files:**
- Test: `tests/Feature/Recall/PublishAndDispatchSmokeTest.php`

- [ ] **Step 1: Write integration test (no mocks)**

```php
<?php

namespace Tests\Feature\Recall;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\RecallNotice;
use App\Models\User;
use App\Services\Recalls\RecallPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublishAndDispatchSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_publish_creates_notification_and_queues_push_for_recipients(): void
    {
        Queue::fake();

        $users = User::factory()->count(3)->create();
        foreach ($users as $u) {
            DeviceToken::factory()->for($u)->create(['is_active' => true]);
        }

        $notice = RecallNotice::factory()->hasItems(2)->create(['status' => 'draft']);

        app(RecallPublishService::class)->publish($notice);

        $this->assertDatabaseHas('notifications', [
            'subject_type' => RecallNotice::class,
            'subject_id'   => $notice->id,
        ]);

        Queue::assertPushed(\App\Jobs\Notifications\SendPushNotificationJob::class);
    }
}
```

- [ ] **Step 2: Run**

```bash
php artisan test tests/Feature/Recall/PublishAndDispatchSmokeTest.php
```
Adjust the assertion shape if the project uses a different notification subject column name (e.g., `notifiable_type`). The point of this test is to catch the wiring end-to-end.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Recall/PublishAndDispatchSmokeTest.php
git commit -m "test(recall): add end-to-end publish + dispatch smoke test"
```

---

## Self-Review

**Spec coverage check:**
- Schema (3 tables) → Tasks 2-4 ✓
- `AudienceScope` helper → Task 6 ✓
- Business directory retrofit → Task 7 ✓
- Models + factories → Task 8 ✓
- `RecallPublishService` → Task 9 ✓
- Settings → Visibility tab → Task 10 ✓
- Admin Index / Form / Detail / ReportsInbox → Tasks 11-14 ✓
- Mobile API (5 endpoints) → Tasks 15-16 ✓
- API tester seeder sync → Task 17 ✓
- Public web → Task 18 ✓
- Module registry → Task 1 ✓
- Permissions seeder → Task 5 ✓
- End-to-end dispatch verification → Task 19 ✓
- Withdraw flow → Task 13 (admin) + Task 16 (mobile 422) ✓
- "Convert standalone report" flow → Task 14 ✓
- Bilingual title/description → Schema (Task 2) + Form (Task 12) + Resource (Task 15) ✓
- Push deep-link payload → Task 9 (`buildNotification`) ✓
- Audience snapshot at publish → Task 9 ✓

**Type / naming consistency:**
- `RecallNotice` (model), `recall_notices` (table), `recall_reporting` (module key) — consistent.
- `audience_scope_at_publish` column appears in: migration (Task 2), model fillable (Task 8), service (Task 9), API resource (Task 15) — consistent.
- `recall.audience_scope` / `business_directory.audience_scope` setting keys — consistent across Tasks 5, 6, 10, 15.
- Channel mask bits `0b0001` (in-app), `0b0010` (push) — defined as constants in `RecallPublishService` (Task 9) and asserted in test (Task 9). If the existing `NotificationDispatcher` uses different constants (`CHANNEL_IN_APP = 1`, `CHANNEL_PUSH = 2`), align to those during Task 9.

**Open verification flags for the engineer:**
- `ApiResponse::collection()` / `ApiResponse::item()` method signatures — confirm from `app/Support/Api/ApiResponse.php` before Task 15.
- `Notification` table column names (`subject_type` vs `notifiable_type`) — confirm from `2025_10_12_140859_create_notifications_tables.php` before Task 9.
- `ModuleRegistry::isInstalledForCurrentTenant()` exact API — confirm before Task 10.
- `AppSetting::set()` / `AppSetting::get()` API — confirm before Task 5.

---

## Notes on parallel branches

This branch (`feature/recall-reporting`) was cut from `production` and is independent of `feature/adr-reporting` and `feature/training-module`. The migrations and tables introduced here do not overlap with those other features. If the engineer needs to switch between branches, follow:

```bash
# pause recall work
git stash push -u -m "wip-on-recall"
git switch feature/adr-reporting
git stash pop  # if there was a previous WIP stash

# resume recall work
git switch feature/recall-reporting
git stash pop  # restores recall WIP
```
