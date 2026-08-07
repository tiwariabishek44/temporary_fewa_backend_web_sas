# Activities Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a tenant module `activities` ("Activities" admin / "Our Works" public) where works are grouped in categories, each work has a banner + captioned photo gallery, title, description, single nullable date, and optional participant tags (linked `Member` **or** free-text name); surfaced via admin Livewire CRUD, Facebook-post-style public pages, and `/api/v1`.

**Architecture:** Brownfield clone of the **Services** module (Category→Item scaffolding, gating, seeding), the **News/Notices** banner+captioned-gallery pattern, and the **Professionals** image-upload trait. Net-new pieces: the unified `activity_members` tag table + a shared `ActivityMedia` presenter + the FB-post Blade component. Build order: **Phase 1 foundation (sequential)** → **Phase 2 admin/public/API (3 parallel worktrees)** → **Phase 3 integration + browser verification**.

**Tech Stack:** Laravel 11 (PHP 8.3), stancl/tenancy (separate tenant DB), Livewire 3, Tailwind (theme tokens), vanilla JS on public layout (no Alpine), Pest/PHPUnit feature tests with `RefreshTwoDatabases`.

## Global Constraints

- **Module key:** `activities`. **Admin label:** "Activities". **Public label/heading:** "Our Works". **Admin prefix:** `admin/activities`. **Public paths:** `/our-works`, `/our-works/{slug}`. **API:** `/api/v1/activity-categories`, `/api/v1/activities`, `/api/v1/activities/{slug}`.
- **Permissions (exact strings):** `activities.view`, `activities.manage`, `activities.categories.manage`. Same strings in route middleware, config, seeder, and Livewire `PermissionHelper::adminCan` checks.
- **Bilingual:** every label/text field is an `_en` / `_ne` pair; `_en` is the required canonical, `_ne` nullable.
- **Date:** single `event_date`, **nullable**. Visibility: single `is_published` boolean (public gate). Seeded demo rows flagged `is_example`.
- **No category banner.** Banner lives only on each Activity.
- **Member display name** = the member's related `User->name` (the `members` table has no name column). Tag resolution must eager-load `member.user`.
- **API envelope:** `App\Support\Api\ApiResponse::success(['items'=>…], $meta)` → `{data, meta, error}`. Lists use `data.items` + `meta.cursors.{next,prev}`. Singles call `->resolve()` on the JsonResource.
- **Public layout has NO Alpine** — interactive JS via `@push('scripts')` + `data-*` attributes only. Build absolute image URLs through `MediaResolver`/`CanonicalHost`, never raw paths.
- **Tenant tables** → after migrations, regenerate `database/schema/tenant-schema.sql` via `php artisan tenants:dump-schema` (never hand-edit). Deploy verifies with `--check`.
- **API change** → update `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit and run `php artisan apis:sync`.
- **Worktree test gotcha:** `php artisan test` from a `.worktrees/` worktree autoloads via main's shared `vendor` → `base_path()` = main → tests main's code, not the worktree's. Every surface worktree MUST run Phase-0 isolation (own `vendor` + `composer dump-autoload`) before trusting test results.
- **Commit hygiene:** branch-guard every commit — `[ "$(git branch --show-current)" = "<branch>" ] || exit 1` — and stage explicit paths only (never `git add -A`/`.`).

---

## Phase 0 — Per-worktree test isolation (run once per worktree before testing)

### Task 0: Make tests run against worktree code, not main

**Files:**
- Modify (local only, not committed): worktree `vendor/`, `.env.testing`

**Steps:**

- [ ] **Step 1:** From the worktree root, give it its own autoloader so `base_path()` resolves locally:

```bash
cd <worktree-path>
composer install --no-interaction --prefer-dist   # own vendor/ (not the symlinked shared one)
composer dump-autoload
```

- [ ] **Step 2:** Provision an isolated test DB pair + copy env (per `parallel_worktree_testing`):

```bash
cp ../../.env.testing .env.testing 2>/dev/null || cp ../../.env .env.testing
# point DB_DATABASE + DB_CENTRAL_DATABASE at worktree-private test schemas, e.g.:
#   DB_DATABASE=oms_activities_tenant_test
#   DB_CENTRAL_DATABASE=oms_activities_central_test
# create both schemas in MySQL before running tests.
```

- [ ] **Step 3:** Sanity check isolation — a throwaway migration in the worktree must be seen by the test runner:

```bash
php artisan test tests/Feature/Activities --env=testing 2>&1 | head -5
# Expected: runs the worktree's tests (0 tests is fine here; confirms no autoload-to-main).
```

> If isolation is impractical for a given worktree, the fallback is **apply-to-main-and-test** (merge foundation to `main` locally first) — but prefer own-vendor isolation for the parallel surfaces.

---

## Phase 1 — Foundation (sequential, in `feature/activities`; blocks Phase 2)

### Task 1: Migrations — 4 tenant tables

**Files:**
- Create: `database/migrations/tenant/2026_06_19_100100_create_activity_categories_table.php`
- Create: `database/migrations/tenant/2026_06_19_100200_create_activities_table.php`
- Create: `database/migrations/tenant/2026_06_19_100300_create_activity_photos_table.php`
- Create: `database/migrations/tenant/2026_06_19_100400_create_activity_members_table.php`

**Interfaces — Produces:** tables `activity_categories`, `activities`, `activity_photos`, `activity_members` with the columns below (every later task depends on these names/types).

- [ ] **Step 1: Write `activity_categories` migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 160);
            $table->string('name_ne', 160)->nullable();
            $table->string('slug', 180)->unique();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_categories');
    }
};
```

- [ ] **Step 2: Write `activities` migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_category_id')->nullable()
                ->constrained('activity_categories')->nullOnDelete();
            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();
            $table->longText('description_en')->nullable();
            $table->longText('description_ne')->nullable();
            $table->date('event_date')->nullable();
            $table->foreignId('banner_file_id')->nullable()
                ->constrained('files')->nullOnDelete();
            $table->boolean('is_published')->default(false)->index();
            $table->boolean('is_example')->default(false)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
```

- [ ] **Step 3: Write `activity_photos` migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('caption_en')->nullable();
            $table->string('caption_ne')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['activity_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_photos');
    }
};
```

- [ ] **Step 4: Write `activity_members` migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('name')->nullable(); // free-text participant when not a Member
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['activity_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_members');
    }
};
```

- [ ] **Step 5: Run migrations against the tenant test connection**

Run: `php artisan migrate --path=database/migrations/tenant --database=mysql --realpath=false 2>&1 | tail -20` (or rely on `RefreshTwoDatabases` in Task 2's test).
Expected: 4 tables created, no FK errors (confirms `files` + `members` exist as FK targets).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add database/migrations/tenant/2026_06_19_1004*.php database/migrations/tenant/2026_06_19_1001*.php database/migrations/tenant/2026_06_19_1002*.php database/migrations/tenant/2026_06_19_1003*.php
git commit -m "feat(activities): tenant migrations for categories/activities/photos/members"
```

---

### Task 2: Models — Activity, ActivityCategory, ActivityPhoto, ActivityMember

**Files:**
- Create: `app/Models/Activity.php`, `app/Models/ActivityCategory.php`, `app/Models/ActivityPhoto.php`, `app/Models/ActivityMember.php`
- Test: `tests/Feature/Activities/ActivityModelTest.php`

**Interfaces — Produces:**
- `Activity`: `category(): BelongsTo`, `banner(): BelongsTo`, `photos(): HasMany` (ordered), `members(): HasMany` (ordered), `scopePublished()`, `scopeOrdered()`, `displayTitle(): string`, `localizedTitle(string): string`, `localizedDescription(string): ?string`.
- `ActivityCategory`: `activities(): HasMany`, `scopeActive()`, `scopeOrdered()`, `localizedName(string): string`.
- `ActivityPhoto`: `activity()`, `file()`, `localizedCaption(string): ?string`.
- `ActivityMember`: `activity()`, `member(): BelongsTo` (nullable), `displayName(): string`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\ActivityMember;
use App\Models\ActivityPhoto;
use App\Models\File;
use App\Models\Member;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivityModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_relations_scopes_and_display_title(): void
    {
        $cat = ActivityCategory::create(['name_en' => 'Events', 'slug' => 'events', 'sort_order' => 1, 'is_active' => true]);
        $banner = File::create(['disk' => 'public', 'path' => 'uploads/activity_banner/b.jpg', 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'scope' => 'public', 'collection' => 'activity_banner']);

        $a = Activity::create([
            'activity_category_id' => $cat->id, 'title_en' => 'Blood Drive', 'slug' => 'blood-drive',
            'description_en' => 'A community blood drive.', 'event_date' => '2026-06-01',
            'banner_file_id' => $banner->id, 'is_published' => true, 'sort_order' => 0,
        ]);
        $photoFile = File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/p.jpg', 'original_name' => 'p.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'scope' => 'public', 'collection' => 'activity_photo']);
        ActivityPhoto::create(['activity_id' => $a->id, 'file_id' => $photoFile->id, 'caption_en' => 'On site', 'sort_order' => 0]);

        $this->assertSame($cat->id, $a->category->id);
        $this->assertSame($banner->id, $a->banner->id);
        $this->assertCount(1, $a->photos);
        $this->assertSame('Blood Drive', $a->displayTitle());
        $this->assertTrue(Activity::published()->whereKey($a->id)->exists());
    }

    public function test_member_tag_display_name_resolves_user_or_free_text(): void
    {
        $a = Activity::create(['title_en' => 'Cleanup', 'slug' => 'cleanup', 'is_published' => false]);
        $user = User::factory()->create(['name' => 'Sita Rai']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $linked = ActivityMember::create(['activity_id' => $a->id, 'member_id' => $member->id, 'sort_order' => 0]);
        $freeText = ActivityMember::create(['activity_id' => $a->id, 'name' => 'Guest Volunteer', 'sort_order' => 1]);

        $this->assertSame('Sita Rai', $linked->fresh()->load('member.user')->displayName());
        $this->assertSame('Guest Volunteer', $freeText->displayName());
    }
}
```

- [ ] **Step 2: Run test, verify it fails**

Run: `php artisan test tests/Feature/Activities/ActivityModelTest.php`
Expected: FAIL — `Class "App\Models\Activity" not found`.

- [ ] **Step 3: Write `ActivityCategory`** (mirror `app/Models/ServiceCategory.php`)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityCategory extends Model
{
    use HasFactory;

    protected $fillable = ['name_en', 'name_ne', 'slug', 'description_en', 'description_ne', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('id');
    }

    public function localizedName(string $locale): string
    {
        return $locale === 'ne' && $this->name_ne ? $this->name_ne : $this->name_en;
    }
}
```

- [ ] **Step 4: Write `Activity`** (mirror `app/Models/News.php` + `Service::displayTitle`)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    use HasFactory;

    protected $fillable = [
        'activity_category_id', 'title_en', 'title_ne', 'slug',
        'description_en', 'description_ne', 'event_date', 'banner_file_id',
        'is_published', 'is_example', 'sort_order', 'created_by',
    ];

    protected $casts = [
        'event_date' => 'date',
        'is_published' => 'boolean',
        'is_example' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    public function banner(): BelongsTo
    {
        return $this->belongsTo(File::class, 'banner_file_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ActivityPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ActivityMember::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderByRaw('event_date IS NULL, event_date DESC')->orderBy('sort_order')->orderByDesc('id');
    }

    public function displayTitle(): string
    {
        return $this->title_en ?: ($this->title_ne ?: ('Activity #'.$this->id));
    }

    public function localizedTitle(string $locale): string
    {
        return $locale === 'ne' && $this->title_ne ? $this->title_ne : $this->title_en;
    }

    public function localizedDescription(string $locale): ?string
    {
        $d = $locale === 'ne' && $this->description_ne ? $this->description_ne : $this->description_en;

        return $d ?: null;
    }
}
```

- [ ] **Step 5: Write `ActivityPhoto`** (mirror `app/Models/NewsAttachment.php`)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityPhoto extends Model
{
    use HasFactory;

    protected $fillable = ['activity_id', 'file_id', 'caption_en', 'caption_ne', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function localizedCaption(string $locale): ?string
    {
        $c = $locale === 'ne' && $this->caption_ne ? $this->caption_ne : $this->caption_en;

        return $c ?: null;
    }
}
```

- [ ] **Step 6: Write `ActivityMember`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityMember extends Model
{
    use HasFactory;

    protected $fillable = ['activity_id', 'member_id', 'name', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** Linked member's user name, else the free-text name, else empty. */
    public function displayName(): string
    {
        if ($this->member_id && $this->member && $this->member->user) {
            return (string) $this->member->user->name;
        }

        return (string) ($this->name ?? '');
    }
}
```

- [ ] **Step 7: Run test, verify it passes**

Run: `php artisan test tests/Feature/Activities/ActivityModelTest.php`
Expected: PASS (2 tests). If `Member::factory()` or `User::factory()` shapes differ, adjust the test setup to the real factories (grep `database/factories/MemberFactory.php`).

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add app/Models/Activity.php app/Models/ActivityCategory.php app/Models/ActivityPhoto.php app/Models/ActivityMember.php tests/Feature/Activities/ActivityModelTest.php
git commit -m "feat(activities): models + relations/scopes with member-tag display resolution"
```

---

### Task 3: Module registration (config + permissions seeder) + registration test

**Files:**
- Modify: `config/modules.php` (add `activities` entry, mirror the `services` entry shape)
- Modify: `database/seeders/RolesAndPermissionsSeeder.php` (add the 3 permission rows in the `descriptions()` array)
- Test: `tests/Feature/Activities/ActivitiesModuleRegistrationTest.php`

**Interfaces — Produces:** `config('modules.activities')` with `permissions` = the 3 strings; module visible to `ModuleRegistry`.

- [ ] **Step 1: Write the failing test** (mirror `ServicesModuleRegistrationTest`)

```php
<?php

namespace Tests\Feature\Activities;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ActivitiesModuleRegistrationTest extends TestCase
{
    public function test_activities_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('activities'));
        $this->assertSame('Activities', ModuleRegistry::get('activities')->name);
    }

    public function test_activities_module_declares_permissions(): void
    {
        $perms = config('modules.activities.permissions');
        $this->assertContains('activities.view', $perms);
        $this->assertContains('activities.manage', $perms);
        $this->assertContains('activities.categories.manage', $perms);
    }
}
```

- [ ] **Step 2: Run test, verify it fails**

Run: `php artisan test tests/Feature/Activities/ActivitiesModuleRegistrationTest.php`
Expected: FAIL — module not registered.

- [ ] **Step 3: Add the `activities` entry to `config/modules.php`** (mirror `services`)

```php
'activities' => [
    'name' => 'Activities',
    'description' => 'Portfolio of works/activities grouped in categories, shown publicly as "Our Works".',
    'icon' => 'photo',
    'color' => 'rose',
    'category' => 'Content',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null, // not plan-gated (see project_plan_gate_unbilled)
    'requires' => [],
    'permissions' => [
        'activities.view',
        'activities.manage',
        'activities.categories.manage',
    ],
    'routes' => [
        'admin_prefix' => 'admin/activities',
    ],
    'version' => '1.0',
],
```

- [ ] **Step 4: Add permission rows to `RolesAndPermissionsSeeder::descriptions()`**

```php
['name' => 'activities.view', 'display_name' => 'View activities', 'group' => 'activities'],
['name' => 'activities.manage', 'display_name' => 'Manage activities', 'group' => 'activities'],
['name' => 'activities.categories.manage', 'display_name' => 'Manage activity categories', 'group' => 'activities'],
```

- [ ] **Step 5: Run test, verify it passes**

Run: `php artisan test tests/Feature/Activities/ActivitiesModuleRegistrationTest.php`
Expected: PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add config/modules.php database/seeders/RolesAndPermissionsSeeder.php tests/Feature/Activities/ActivitiesModuleRegistrationTest.php
git commit -m "feat(activities): register module + seed permissions"
```

---

### Task 4: Sidebar nav + sector availability

**Files:**
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (add `if ($modules['activities'] ?? false)` block near the services block ~line 333)
- Verify: `database/seeders/ModuleSectorSeeder.php` already iterates `ModuleRegistry::all()` — **no edit needed**, but confirm it runs in deploy (`new_module_rollout_steps`).

**Interfaces — Consumes:** routes `admin.activities.index` / `admin.activities.categories` (defined in Task 6 — names fixed now).

- [ ] **Step 1: Add the nav block** (mirror the services block exactly)

```php
if ($modules['activities'] ?? false) {
    $rawGroups[] = [
        'title' => __('Activities'),
        'items' => [
            ['label' => __('activities.activities'), 'route' => 'admin.activities.index', 'permission' => 'activities.view', 'icon' => 'nav-admin-professionals'],
            ['label' => __('activities.categories'), 'route' => 'admin.activities.categories', 'permission' => 'activities.categories.manage', 'icon' => 'nav-admin-professionals'],
        ],
    ];
}
```

- [ ] **Step 2:** Add lang keys — create/extend `lang/en/activities.php` and `lang/ne/activities.php` with at least `activities`, `categories`, `activity_saved`, `activity_deleted`, `our_works` keys (mirror `lang/en/services.php`).

- [ ] **Step 3: Commit** (nav + lang; routes land in Task 6, so this won't be browser-tested until then)

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add app/Support/Navigation/AdminNavBuilder.php lang/en/activities.php lang/ne/activities.php
git commit -m "feat(activities): admin sidebar group + lang scaffolding"
```

---

### Task 5: Shared presenter — `ActivityMedia` (DRY across public + API) + `ActivityService`

**Files:**
- Create: `app/Support/Activities/ActivityMedia.php`
- Create: `app/Services/Activities/ActivityService.php`
- Test: `tests/Feature/Activities/ActivityServiceTest.php`

**Interfaces — Produces:**
- `ActivityMedia::images(Activity $a): array` → ordered `[['file_id'=>int,'url'=>string,'caption'=>?string], …]` with the banner first (when set) then `photos`. Consumed by the public Blade component **and** the API resource.
- `ActivityMedia::tags(Activity $a, string $locale): array` → `[['member_id'=>?int,'name'=>string], …]` resolved display names.
- `ActivityService::rules(): array` — validation rules for the admin form.
- `ActivityService::save(array $input, ?Activity $existing): Activity` — persists scalars + slug + syncs `photos` (from `[{file_id,caption_en,caption_ne,sort_order}]`) + syncs `members` (from `[{member_id|name,sort_order}]`). Does NOT handle file uploads (the Livewire trait does, then passes `file_id`s).

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use App\Models\File;
use App\Services\Activities\ActivityService;
use App\Support\Activities\ActivityMedia;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_creates_activity_with_slug_photos_and_member_tags(): void
    {
        $banner = File::create(['disk' => 'public', 'path' => 'uploads/activity_banner/b.jpg', 'original_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_banner']);
        $photo = File::create(['disk' => 'public', 'path' => 'uploads/activity_photo/p.jpg', 'original_name' => 'p.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'scope' => 'public', 'collection' => 'activity_photo']);

        $activity = app(ActivityService::class)->save([
            'title_en' => 'Health Camp', 'title_ne' => null, 'description_en' => 'Free checkups',
            'event_date' => '2026-05-10', 'banner_file_id' => $banner->id, 'is_published' => true,
            'activity_category_id' => null,
            'photos' => [['file_id' => $photo->id, 'caption_en' => 'Queue', 'caption_ne' => null, 'sort_order' => 0]],
            'members' => [['name' => 'Dr. Guest', 'sort_order' => 0]],
        ], null);

        $this->assertSame('health-camp', $activity->slug);
        $this->assertCount(1, $activity->photos);
        $this->assertCount(1, $activity->members);
        $this->assertSame('Dr. Guest', $activity->members->first()->displayName());

        $images = ActivityMedia::images($activity->fresh(['banner', 'photos.file']));
        $this->assertCount(2, $images); // banner first, then 1 photo
        $this->assertSame($banner->id, $images[0]['file_id']);
    }

    public function test_save_requires_member_id_or_name_per_tag(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(ActivityService::class)->save([
            'title_en' => 'X', 'is_published' => false,
            'members' => [['sort_order' => 0]], // neither member_id nor name
        ], null);
    }
}
```

- [ ] **Step 2: Run test, verify it fails** — `php artisan test tests/Feature/Activities/ActivityServiceTest.php` → FAIL (classes missing).

- [ ] **Step 3: Write `ActivityMedia`**

```php
<?php

namespace App\Support\Activities;

use App\Models\Activity;
use App\Support\Media\MediaResolver; // confirm exact resolver class via: grep -r "class MediaResolver" app

class ActivityMedia
{
    /** @return array<int, array{file_id:int,url:string,caption:?string}> banner first, then photos. */
    public static function images(Activity $activity, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];

        if ($activity->banner) {
            $out[] = ['file_id' => $activity->banner->id, 'url' => $activity->banner->url(), 'caption' => null];
        }
        foreach ($activity->photos as $photo) {
            if (! $photo->file) {
                continue;
            }
            $out[] = ['file_id' => $photo->file->id, 'url' => $photo->file->url(), 'caption' => $photo->localizedCaption($locale)];
        }

        return $out;
    }

    /** @return array<int, array{member_id:?int,name:string}> */
    public static function tags(Activity $activity, ?string $locale = null): array
    {
        return $activity->members->map(fn ($m) => [
            'member_id' => $m->member_id,
            'name' => $m->displayName(),
        ])->all();
    }
}
```

> Confirm `File::url()` exists (item 15 confirms `url()` returns a signed/public Storage URL). If public files need the canonical-host absolute URL, route through `MediaResolver::url($file)` instead — grep `app/Support` for the resolver and match the News public usage.

- [ ] **Step 4: Write `ActivityService`** (slug via `Illuminate\Support\Str::slug` with uniqueness suffix)

```php
<?php

namespace App\Services\Activities;

use App\Models\Activity;
use App\Models\ActivityMember;
use App\Models\ActivityPhoto;
use Illuminate\Support\Str;

class ActivityService
{
    /** @return array<string, array<int,mixed>> */
    public function rules(): array
    {
        return [
            'title_en' => ['required', 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'event_date' => ['nullable', 'date'],
            'activity_category_id' => ['nullable', 'integer', 'exists:activity_categories,id'],
            'banner_file_id' => ['nullable', 'integer', 'exists:files,id'],
            'is_published' => ['boolean'],
        ];
    }

    public function save(array $input, ?Activity $existing = null): Activity
    {
        $activity = $existing ?? new Activity;
        $activity->fill([
            'activity_category_id' => $input['activity_category_id'] ?? null,
            'title_en' => $input['title_en'],
            'title_ne' => $input['title_ne'] ?? null,
            'description_en' => $input['description_en'] ?? null,
            'description_ne' => $input['description_ne'] ?? null,
            'event_date' => $input['event_date'] ?? null,
            'banner_file_id' => $input['banner_file_id'] ?? null,
            'is_published' => (bool) ($input['is_published'] ?? false),
        ]);
        if (! $activity->slug) {
            $activity->slug = $this->uniqueSlug($input['title_en']);
        }
        $activity->save();

        $this->syncPhotos($activity, $input['photos'] ?? []);
        $this->syncMembers($activity, $input['members'] ?? []);

        return $activity->load(['photos', 'members']);
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'activity';
        $slug = $base;
        $i = 2;
        while (Activity::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function syncPhotos(Activity $activity, array $photos): void
    {
        $activity->photos()->delete();
        foreach ($photos as $p) {
            if (empty($p['file_id'])) {
                continue;
            }
            ActivityPhoto::create([
                'activity_id' => $activity->id,
                'file_id' => $p['file_id'],
                'caption_en' => $p['caption_en'] ?? null,
                'caption_ne' => $p['caption_ne'] ?? null,
                'sort_order' => $p['sort_order'] ?? 0,
            ]);
        }
    }

    private function syncMembers(Activity $activity, array $members): void
    {
        $activity->members()->delete();
        foreach ($members as $m) {
            $memberId = $m['member_id'] ?? null;
            $name = isset($m['name']) ? trim((string) $m['name']) : null;
            if (! $memberId && ($name === null || $name === '')) {
                throw new \InvalidArgumentException('Each tag needs a member_id or a name.');
            }
            ActivityMember::create([
                'activity_id' => $activity->id,
                'member_id' => $memberId ?: null,
                'name' => $memberId ? null : $name,
                'sort_order' => $m['sort_order'] ?? 0,
            ]);
        }
    }
}
```

- [ ] **Step 5: Run test, verify it passes** — `php artisan test tests/Feature/Activities/ActivityServiceTest.php` → PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add app/Support/Activities/ActivityMedia.php app/Services/Activities/ActivityService.php tests/Feature/Activities/ActivityServiceTest.php
git commit -m "feat(activities): ActivityService (save/sync) + ActivityMedia presenter"
```

---

### Task 6: Routes (admin + public + api stubs) + image trait + factories + seeder + schema dump

**Files:**
- Modify: `routes/tenant-web.php` (admin `module:activities` group + public `/our-works` group)
- Modify: `routes/tenant-api.php` (api group — controllers land in Task 11, reference the class names now)
- Create: `app/Support/Activities/StoresActivityImages.php` (mirror `StoresProfessionalImages`)
- Create: `database/factories/ActivityFactory.php`, `ActivityCategoryFactory.php`
- Create: `database/seeders/ActivitiesSeeder.php` (first-install-guarded, `is_example` rows)
- Modify: `database/schema/tenant-schema.sql` (regenerate)
- Test: `tests/Feature/Activities/ActivitiesSeederTest.php`

**Interfaces — Produces:** named routes `admin.activities.{index,create,edit,categories}`, public `public.activities.{index,show}` (or the repo's public route-name convention), api route names; `StoresActivityImages` trait with `$bannerUpload` (single), `$galleryUploads` (array) properties + `persistActivityBanner(): ?int` and `storeGalleryUploads(): array` (returns `[file_id,…]`).

- [ ] **Step 1:** Add the **admin** route group to `routes/tenant-web.php` (mirror the services block, item 6):

```php
// Activities module — admin
Route::middleware('module:activities')->prefix('admin/activities')->name('admin.activities.')->group(function (): void {
    Route::get('/', \App\Livewire\Admin\Activities\ActivitiesPage::class)
        ->middleware('admin.permission:activities.view')->name('index');
    Route::get('/create', \App\Livewire\Admin\Activities\ActivityForm::class)
        ->middleware('admin.permission:activities.manage')->name('create');
    Route::get('/{activityId}/edit', \App\Livewire\Admin\Activities\ActivityForm::class)
        ->whereNumber('activityId')->middleware('admin.permission:activities.manage')->name('edit');
    Route::get('/categories', \App\Livewire\Admin\Activities\CategoriesPage::class)
        ->middleware('admin.permission:activities.categories.manage')->name('categories');
});
```

- [ ] **Step 2:** Add the **public** route group (mirror the public News/Notices routes — grep `routes/tenant-web.php` for the news public group to match its middleware + name convention):

```php
// Activities — public "Our Works"
Route::middleware('module:activities')->prefix('our-works')->name('public.activities.')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\Public\ActivitiesController::class, 'index'])->name('index');
    Route::get('/{slug}', [\App\Http\Controllers\Public\ActivitiesController::class, 'show'])->name('show');
});
```

- [ ] **Step 3:** Add the **api** group to `routes/tenant-api.php` (controllers in Task 11):

```php
Route::prefix('v1')->group(function (): void {
    Route::get('activity-categories', [\App\Http\Controllers\Api\V1\Activities\ActivityCategoryController::class, 'index']);
    Route::get('activities', [\App\Http\Controllers\Api\V1\Activities\ActivityController::class, 'index']);
    Route::get('activities/{slug}', [\App\Http\Controllers\Api\V1\Activities\ActivityController::class, 'show']);
});
```

- [ ] **Step 4:** Write `StoresActivityImages` trait (mirror item 10):

```php
<?php

namespace App\Support\Activities;

use App\Models\File;

/** Host component declares: public $bannerUpload; public array $galleryUploads = []; (WithFileUploads). */
trait StoresActivityImages
{
    protected function storeActivityImage($upload, string $collection): File
    {
        $disk = 'public';
        $path = $upload->store('uploads/'.$collection, $disk);

        return File::query()->create([
            'disk' => $disk, 'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType(), 'size' => $upload->getSize(),
            'scope' => 'public', 'collection' => $collection,
        ]);
    }
}
```

- [ ] **Step 5:** Write factories (`ActivityFactory`, `ActivityCategoryFactory`) — minimal, used by tests/seeder. Mirror an existing factory's structure (grep `database/factories/ServiceFactory.php` or `NewsFactory.php`).

- [ ] **Step 6:** Write `ActivitiesSeeder` — guarded so it no-ops when `Activity::exists()`; creates 2 example categories + 3 `is_example` activities (placeholder text, no real files — `banner_file_id` null is fine). Mirror the Services example-seeding guard.

- [ ] **Step 7: Write the failing seeder test**

```php
<?php

namespace Tests\Feature\Activities;

use App\Models\Activity;
use Database\Seeders\ActivitiesSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ActivitiesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_examples_once_and_is_idempotent(): void
    {
        (new ActivitiesSeeder)->run();
        $first = Activity::count();
        $this->assertGreaterThan(0, $first);
        $this->assertTrue(Activity::where('is_example', true)->exists());

        (new ActivitiesSeeder)->run(); // re-run
        $this->assertSame($first, Activity::count()); // no duplicates
    }
}
```

- [ ] **Step 8: Run** — `php artisan test tests/Feature/Activities/ActivitiesSeederTest.php` → iterate until PASS.

- [ ] **Step 9: Regenerate tenant schema dump**

Run: `php artisan tenants:dump-schema` then `php artisan tenants:dump-schema --check`
Expected: `tenant-schema.sql` now contains the 4 `activity*` tables; `--check` reports current.

- [ ] **Step 10: Commit**

```bash
[ "$(git branch --show-current)" = "feature/activities" ] || exit 1
git add routes/tenant-web.php routes/tenant-api.php app/Support/Activities/StoresActivityImages.php database/factories/ActivityFactory.php database/factories/ActivityCategoryFactory.php database/seeders/ActivitiesSeeder.php database/schema/tenant-schema.sql tests/Feature/Activities/ActivitiesSeederTest.php
git commit -m "feat(activities): routes, image trait, factories, guarded seeder, schema dump"
```

> **Foundation gate:** run `php artisan test tests/Feature/Activities` — all green. This commit is the base Phase 2 branches from. Merge `feature/activities` foundation forward, then create the 3 surface worktrees off this commit.

---

## Phase 2 — Surfaces (3 parallel worktrees off the foundation commit)

> Each surface worktree runs **Task 0** (isolation) first. Routes/config/nav are already wired by Phase 1; surfaces add **new** files only (Livewire components + views; public controller + Blade; API controllers + resources). Route blocks already reference the class names, so no shared-file edits are needed here — avoiding cross-worktree collisions.

### Worktree A — Admin

#### Task 7: `ActivitiesPage` + `CategoriesPage` (list/delete/CRUD)

**Files:**
- Create: `app/Livewire/Admin/Activities/ActivitiesPage.php` (mirror item 8 `ServicesPage`), view `resources/views/livewire/admin/activities/activities-page.blade.php`
- Create: `app/Livewire/Admin/Activities/CategoriesPage.php` + view (mirror `Services/CategoriesPage`)
- Test: `tests/Feature/Activities/Admin/ActivitiesPageTest.php`

**Interfaces — Consumes:** `Activity`, `ActivityCategory`, `PermissionHelper::adminCan`, `#[Layout]`/`->layout('layouts.dashboard')`, `InteractsWithToasts`.

- [ ] **Step 1: Write failing Livewire test** (include the per-file `actingAsAdminWithPermissions` helper from item 16c, group `'activities'`):

```php
public function test_index_lists_published_and_draft_for_admin(): void
{
    $this->actingAsAdminWithPermissions(['activities.view']);
    $a = Activity::create(['title_en' => 'Camp', 'slug' => 'camp', 'is_published' => false]);
    Livewire::test(\App\Livewire\Admin\Activities\ActivitiesPage::class)
        ->assertOk()->assertSee('Camp');
}

public function test_delete_requires_manage_permission(): void
{
    $this->actingAsAdminWithPermissions(['activities.view']); // no manage
    $a = Activity::create(['title_en' => 'Camp', 'slug' => 'camp', 'is_published' => false]);
    Livewire::test(\App\Livewire\Admin\Activities\ActivitiesPage::class)
        ->call('delete', $a->id)->assertForbidden();
}
```

- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement `ActivitiesPage` (mirror `ServicesPage`: `WithPagination`, `mount` 403-gate on `activities.view`, `delete` gate on `activities.manage`, `render` paginate `Activity::with('category')->orderByDesc('id')->paginate(20)`, `->layout('layouts.dashboard')`). Implement `CategoriesPage` (CRUD mirror). Build views with theme tokens (`text-text`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:` — per `tenant_admin_design_tokens`). **Step 4:** Run → PASS. **Step 5:** HTTP smoke (Task 9). **Step 6:** Commit (explicit paths, branch-guard the surface branch).

#### Task 8: `ActivityForm` (banner upload, gallery manager, member tagger)

**Files:**
- Create: `app/Livewire/Admin/Activities/ActivityForm.php` (mirror item 7 `ServiceForm` + `use StoresActivityImages`)
- Create: view `resources/views/livewire/admin/activities/activity-form.blade.php` (cropper for banner ~16:9; repeatable gallery rows with caption + reorder; member-tagger: searchable Member dropdown OR free-text name input, reorderable)
- Test: `tests/Feature/Activities/Admin/ActivityFormTest.php`

**Interfaces — Consumes:** `ActivityService::rules()/save()`, `StoresActivityImages`, `ActivityCategory::active()->ordered()`, `Member` search (`Member::whereHas('user', fn($q)=>$q->where('name','like',"%$term%"))->with('user')`).

- [ ] **Step 1: Write failing test** — assert create persists scalars + a member tag + a gallery file_id through `save()`; assert validation rejects empty `title_en`; assert a free-text-only tag is accepted and a member-linked tag resolves `displayName()`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement: properties for scalar fields + `$bannerUpload` + `$galleryUploads[]` + `$galleryCaptions[]` + `$tags[]` (each `['member_id'=>null,'name'=>'']`). `updatedBannerUpload`/`updatedGalleryUploads` validate aspect/size (banner ~16:9 via `ApproximateAspectRatio`, ≤8MB). `save()`: persist uploads → file_ids via trait, build `photos`/`members` arrays, call `ActivityService::save`, toast, redirect to `admin.activities.index`. `mount(?int $activityId)`: 403-gate `activities.manage`, hydrate from model (load photos+members) on edit. `render()->layout('layouts.dashboard')`. **Step 4:** Run → PASS. **Step 5:** Commit.

#### Task 9: Admin HTTP smoke (catches what `Livewire::test` misses)

**Files:** Test: `tests/Feature/Activities/Admin/ActivitiesHttpSmokeTest.php`

- [ ] **Step 1:** With the module enabled + an admin with all 3 perms, `get()` each full page and assert 200 (not 500) + the layout renders: `/admin/activities`, `/admin/activities/create`, `/admin/activities/{id}/edit`, `/admin/activities/categories`. (Per `livewire_fullpage_testing_gap` — `Livewire::test` renders only the fragment and misses layout-500/dead-button/mount-param 404.) Note `tenant_api_tests_404_locally`/tenant-context caveats: these are tenant-web routes; follow the existing Services/Professionals HTTP-smoke setup for tenant context. **Step 2:** Run → iterate to green. **Step 3:** Commit.

### Worktree B — Public (Facebook-post style)

#### Task 10: Public controller + FB post-card component + feed/detail pages

**Files:**
- Create: `app/Http/Controllers/Public/ActivitiesController.php` (mirror the public News controller — grep for it)
- Create: `resources/views/components/activities/post-card.blade.php` (reusable)
- Create: `resources/views/public/activities/index.blade.php` (feed + category filter), `resources/views/public/activities/show.blade.php` (expanded post)
- Create: `resources/js` snippet via `@push('scripts')` for the mosaic lightbox (vanilla JS)
- Test: `tests/Feature/Activities/Public/PublicActivitiesTest.php`

**Interfaces — Consumes:** `Activity::published()->ordered()` (+ `with('banner','photos.file','members.member.user','category')`), `ActivityMedia::images()`, `ActivityMedia::tags()`. **Category filter:** `?category=<slug>`.

- [ ] **Step 1: Write failing test:**

```php
public function test_feed_shows_published_only_and_filters_by_category(): void
{
    // published activity in cat A appears; unpublished hidden; ?category=b excludes A
    // assertOk + assertSee(title) + assertDontSee(unpublished title)
}
public function test_detail_page_renders_gallery_and_tags(): void
{
    // GET /our-works/{slug} -> 200, sees title, a caption, and a member display name
}
```

- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement controller `index` (feed: published+ordered, optional category filter, `with(...)`, paginate/`cursorPaginate`, pass categories for the filter) and `show` (find by slug or 404, eager-load). **Step 4: Build the FB post-card** — header (tenant logo+name+timestamp = `event_date?->translatedFormat('M j, Y')` else created), body (title bold + description), **photo mosaic** driven by `ActivityMedia::images($activity)` count: 1=full, 2=2col, 3=1+2, 4=2×2, 5+=2×2 with `+N` overlay on the 4th tile; each tile `data-img-index` + `data-lightbox-group="activity-{id}"`; **tag line** "with **A**, **B** and N others" from `ActivityMedia::tags()`. CSS grid via `grid-template-areas` per count (no Alpine). **Step 5: Lightbox JS** via `@push('scripts')` — vanilla: click tile → open overlay, arrow/swipe through `images`, ESC to close; read data from `data-*`. Use **frontend-design** guidance so it reads as an intentional FB post. **Step 6:** Run test → PASS. **Step 7:** Commit.

### Worktree C — API

#### Task 11: API controllers + resources + endpoint-docs seeder

**Files:**
- Create: `app/Http/Controllers/Api/V1/Activities/ActivityController.php`, `ActivityCategoryController.php`
- Create: `app/Http/Resources/ActivityResource.php`, `ActivityCategoryResource.php`
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php` (3 entries)
- Test: `tests/Feature/Activities/Api/ActivityApiResourceTest.php` (assert resource/controller at service level — `tenant_api_tests_404_locally` means raw `getJson('/api/v1/...')` 404s without tenant context; assert via resource `->toArray()` + controller invocation with a faked tenant, mirroring existing v1 tests)

**Interfaces — Consumes:** `ApiResponse::success(['items'=>…], $meta)`, `Activity::published()->ordered()`, `ActivityMedia`, cursor pagination → `meta.cursors.{next,prev}`.

- [ ] **Step 1: Write failing test** — `ActivityResource::make($activity->load('banner','photos.file','members.member.user','category'))->resolve()` returns `id, slug, title, description, event_date, category{...}, images[], tags[]`. **Step 2:** Run → FAIL. **Step 3:** Implement `ActivityResource::toArray` (use `ActivityMedia::images`/`tags`; localized title/description via `?lang`); `ActivityController@index` (published+ordered, optional `?category`, `cursorPaginate(15)`, envelope `data.items` + `meta.cursors`), `@show` (by slug, `->resolve()`); `ActivityCategoryController@index` (active+ordered). **Step 4:** Add 3 `ApiEndpointDescriptionsSeeder` rows (item 19 shape) + run `php artisan apis:sync`. **Step 5:** Run test → PASS. **Step 6:** Commit.

---

## Phase 3 — Integration & verification

### Task 12: Merge surfaces → run full suite → review → browser-verify → deploy gate

- [ ] **Step 1:** Merge worktrees A/B/C back into `feature/activities` sequentially; resolve any overlap (route blocks were pre-wired in Phase 1, so expect new-file-only merges).
- [ ] **Step 2:** From an isolated `feature/activities` checkout (own vendor), run the full module suite + a broad sanity sweep:

```bash
php artisan test tests/Feature/Activities
php artisan test  # full suite — confirm zero regressions vs main
```

- [ ] **Step 3: Adversarial review gate** — dispatch a code-review agent on the full diff vs `main` (the review gate is mandatory; green tests alone are not sufficient — `subagent_orchestration_protocol`).
- [ ] **Step 4: Real-browser verification** (tests cannot catch the vanilla-JS mosaic/lightbox — `public_pages_no_alpine`). Run a tenant locally (`run_tenant_site_locally`): enable the `activities` module for the tenant (superadmin toggle → `setInstalled`; confirm `module_sector` availability + permissions seeded — `new_module_rollout_steps`), seed example data, then verify in a real browser: admin create/edit (banner crop, gallery reorder, member tag search + free-text), public `/our-works` feed (mosaic layouts for 1/2/3/4/5+ photos, `+N` overlay), lightbox open/swipe/close, detail page, and the API endpoints via curl.
- [ ] **Step 5:** Confirm `tenants:dump-schema --check` is current.
- [ ] **Step 6: Merge/deploy gate** — open PR; **ask the user before merge+deploy** (it reaches production — `never_deploy_without_asking`). After merge: ff `main`, delete branch (local+remote), remove worktrees, sync. Ensure deploy seeds `ModuleSectorSeeder` (not auto-run by deploy — `new_module_rollout_steps`).

---

## Self-Review

**Spec coverage:** §1 purpose → Tasks 1–11. §3 module shell/gating → Tasks 3 (config+perms), 4 (sidebar+sector), 6 (routes). §4 data model → Task 1 (4 tables) + Task 2 (models). §5 admin UX → Tasks 7–9. §6 FB-post public → Task 10. §7 API → Task 11. §8 image handling → Task 6 trait + Task 8 form. §9 seeding → Task 6. §10 tests → every task + Tasks 9, 10, 11, 12. §11 provisioning → Task 6 step 9 + Task 12. §14 build strategy → phase structure. **No gaps.**

**Placeholder scan:** No "TBD/implement later". Two deliberate verify-against-repo notes (the `MediaResolver`/`File::url()` choice in Task 5; locating the public News controller + factory shapes in Task 6) are flagged with the exact grep to run — accurate for a brownfield clone, not placeholders.

**Type consistency:** `ActivityService::save($input, $existing)` signature, `ActivityMedia::images()/tags()` shapes, route names (`admin.activities.*`, `public.activities.*`), permission strings, and `displayName()` are used identically across Tasks 2/5/7/8/10/11. Member display via `member.user.name` is consistent with the Global Constraint. Slug field present in migration (Task 1), populated in `ActivityService::uniqueSlug` (Task 5), used by public `show` (Task 10) and API `show` (Task 11).
