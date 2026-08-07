# Saving Schemes Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a cooperative-sector `saving_schemes` module — admin CRUD for schemes + categories, a public (no-auth) REST API, a public website page, and a Flutter integration doc — all bilingual (EN/NE).

**Architecture:** Mirrors the existing `professionals` module: two tenant-scoped tables (`saving_scheme_categories`, `saving_schemes`), Eloquent models with query scopes, a tabbed admin host Livewire component (`SavingSchemesPage`) with child tables + separate create/edit routed components, public `Api\V1\SavingSchemes\*` controllers using `ApiResponse::success`, and Blade public pages. Attaches to the existing `cooperative` sector via the `config/modules.php` manifest; module-gated everywhere via `module:saving_schemes` middleware.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum (not used here — endpoints are public), Tailwind 4, MySQL (tenant DB), PHPUnit with `Tests\Concerns\RefreshTwoDatabases`.

**Spec:** `docs/superpowers/specs/2026-06-07-saving-schemes-module-design.md`

**Reference files to open before starting** (read these — the plan mirrors them):
- Manifest entry shape: `config/modules.php` (the `'loans'` block, ~line 341).
- Models/scopes: `app/Models/Professional.php`, `app/Models/ProfessionalCategory.php`.
- API controller + envelope: `app/Http/Controllers/Api/V1/Professionals/ApiProfessionalController.php`, `app/Support/Api/ApiResponse.php`.
- Resource: `app/Http/Resources/ProfessionalResource.php`, `ProfessionalCategoryResource.php`.
- Tabbed admin host: `app/Livewire/Admin/Professionals/ProfessionalsPage.php` + its blade `resources/views/livewire/admin/professionals/professionals-page.blade.php`.
- Admin table/form components + blades under `app/Livewire/Admin/Professionals/` and `resources/views/livewire/admin/professionals/`.
- Public controller + views: `app/Http/Controllers/Web/ProfessionalsPublicController.php`, `resources/views/public/professionals/{index,show}.blade.php`.
- Routes: `routes/tenant-api.php` (~line 204), `routes/tenant-web.php` (public ~239, admin ~481).
- Permissions: `database/seeders/RolesAndPermissionsSeeder.php` (`$permissions` array ~line 121; `loans.*` block).
- Nav: `resources/views/layouts/dashboard.blade.php` (`'loans'` group ~line 259).
- Tests: `tests/Feature/Admin/ProfessionalsPageTest.php` (admin Livewire test harness + `actingAsAdminWithPermissions`).

**Branch:** `worktree-feature+saving-schemes` (already created, based on `origin/main` @ `e0495b8`). Run everything from the worktree dir `web/.claude/worktrees/feature+saving-schemes`.

**Commit discipline:** Verify the branch in the SAME bash invocation as every commit, stage explicit paths only:
```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add <explicit paths>
git commit -m "..."
```

**Test command:** `php artisan test --filter=SavingScheme` (per-component: `php artisan test tests/Unit/Modules/SavingSchemes/SavingSchemeScopeTest.php`). Full module suite target: ~12 tests.

---

## File Structure

**Create:**
- `database/migrations/tenant/2026_06_07_000001_create_saving_scheme_categories_table.php`
- `database/migrations/tenant/2026_06_07_000002_create_saving_schemes_table.php`
- `app/Models/SavingSchemeCategory.php`
- `app/Models/SavingScheme.php`
- `database/factories/SavingSchemeCategoryFactory.php`
- `database/factories/SavingSchemeFactory.php`
- `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeController.php`
- `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeCategoryController.php`
- `app/Http/Resources/SavingSchemeResource.php`
- `app/Http/Resources/SavingSchemeCategoryResource.php`
- `app/Http/Controllers/Web/SavingSchemesPublicController.php`
- `app/Livewire/Admin/SavingSchemes/SavingSchemesPage.php`
- `app/Livewire/Admin/SavingSchemes/SavingSchemeTable.php`
- `app/Livewire/Admin/SavingSchemes/SavingSchemeForm.php` (create + edit, mode-driven)
- `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryTable.php`
- `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryForm.php` (create + edit, mode-driven)
- `resources/views/livewire/admin/saving-schemes/saving-schemes-page.blade.php`
- `resources/views/livewire/admin/saving-schemes/saving-scheme-table.blade.php`
- `resources/views/livewire/admin/saving-schemes/saving-scheme-form.blade.php`
- `resources/views/livewire/admin/saving-schemes/saving-scheme-category-table.blade.php`
- `resources/views/livewire/admin/saving-schemes/saving-scheme-category-form.blade.php`
- `resources/views/public/saving-schemes/index.blade.php`
- `resources/views/public/saving-schemes/show.blade.php`
- `lang/en/saving_schemes.php`, `lang/ne/saving_schemes.php`
- `database/seeders/SavingSchemeCategorySeeder.php`
- `docs/30-modules/saving-schemes/api-integration.md`
- Tests under `tests/Unit/Modules/SavingSchemes/` and `tests/Feature/Modules/SavingSchemes/`

**Modify:**
- `config/modules.php` (add `saving_schemes` manifest entry)
- `database/seeders/RolesAndPermissionsSeeder.php` (add 4 permissions)
- `database/seeders/ApiEndpointDescriptionsSeeder.php` (add 3 endpoint entries)
- `routes/tenant-api.php` (3 public routes)
- `routes/tenant-web.php` (public + admin routes)
- `resources/views/layouts/dashboard.blade.php` (nav group)
- `lang/en/nav.php`, `lang/ne/nav.php` (nav keys)

---

## Phase 1 — Backbone (manifest, migrations, models, scopes)

### Task 1: Module manifest entry + permissions

**Files:**
- Modify: `config/modules.php`
- Modify: `database/seeders/RolesAndPermissionsSeeder.php`

- [ ] **Step 1: Add the manifest entry.** In `config/modules.php`, immediately after the `'loans' => [ ... ],` block, add:

```php
    'saving_schemes' => [
        'name' => 'Saving Schemes',
        'description' => 'Cooperative savings-scheme catalogue (बचत किसिम) — types, interest rates, and deposit terms.',
        'icon' => 'bank',
        'color' => '#0F766E',
        'category' => 'Finance',
        'default_sectors' => ['cooperative'],
        'default_install' => false,
        'plan_capability' => 'finance',
        'permissions' => [
            'saving_schemes.view',
            'saving_schemes.create',
            'saving_schemes.update',
            'saving_schemes.delete',
        ],
        'routes' => [
            'admin_prefix' => 'admin/saving-schemes',
            'api_prefix' => 'api/v1/saving-schemes',
        ],
        'version' => '1.0',
    ],
```

- [ ] **Step 2: Declare the permissions.** In `database/seeders/RolesAndPermissionsSeeder.php`, in the `$permissions` array right after the `professionals.*` block (~line 138), add:

```php
            ['name' => 'saving_schemes.view', 'display_name' => 'View saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.create', 'display_name' => 'Create saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.update', 'display_name' => 'Update saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.delete', 'display_name' => 'Delete saving schemes', 'group' => 'saving_schemes'],
```

(The `superadmin` role already receives every permission via `$allPermissionIds->keys()->all()`, so no role list needs editing.)

- [ ] **Step 3: Verify the manifest parses + module is registered for the sector.**

Run:
```bash
php artisan tinker --execute="echo collect(config('modules.modules'))->has('saving_schemes') ? 'manifest-ok' : 'MISSING'; echo PHP_EOL; echo in_array('cooperative', config('modules.modules.saving_schemes.default_sectors')) ? 'sector-ok' : 'MISSING';"
```
Expected: `manifest-ok` then `sector-ok`.

> NOTE: the exact config key (`modules.modules` vs top-level array) may differ — open `config/modules.php` and adapt the tinker path to however the file returns its array. If the file `return [...]` is a flat map of module keys, use `config('modules.saving_schemes')`.

- [ ] **Step 4: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add config/modules.php database/seeders/RolesAndPermissionsSeeder.php
git commit -m "feat(saving-schemes): register module manifest + permissions"
```

---

### Task 2: Migrations

**Files:**
- Create: `database/migrations/tenant/2026_06_07_000001_create_saving_scheme_categories_table.php`
- Create: `database/migrations/tenant/2026_06_07_000002_create_saving_schemes_table.php`

- [ ] **Step 1: Categories migration.** Create `database/migrations/tenant/2026_06_07_000001_create_saving_scheme_categories_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_scheme_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_ne', 150);
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_scheme_categories');
    }
};
```

- [ ] **Step 2: Schemes migration.** Create `database/migrations/tenant/2026_06_07_000002_create_saving_schemes_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saving_scheme_category_id')
                ->constrained('saving_scheme_categories')
                ->restrictOnDelete();
            $table->string('name_en', 200);
            $table->string('name_ne', 200);
            $table->decimal('interest_rate', 5, 2)->default(0); // annual %
            $table->text('deposit_terms_en')->nullable();       // deposit/maturity duration (पुगिकरण अवधि)
            $table->text('deposit_terms_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->enum('status', ['draft', 'active', 'closed'])->default('active');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by_admin_id')->nullable()
                ->constrained('admin_users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['saving_scheme_category_id', 'is_published']);
            $table->index(['status', 'is_published']);
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_schemes');
    }
};
```

- [ ] **Step 3: Run the tenant migrations against the test DB to confirm they build.**

Run:
```bash
php artisan migrate --path=database/migrations/tenant --database=tenant_test 2>&1 | tail -5 || php artisan test tests/Unit/Modules 2>&1 | tail -5
```
Expected: migrations run without error (or, if the tenant_test connection differs in this worktree, defer verification to Task 3 where `RefreshTwoDatabases` runs them). Confirm both tables appear.

> NOTE: tenant migrations are auto-run by the `RefreshTwoDatabases` trait in tests. If running them standalone is awkward in this worktree, skip the manual run and rely on Task 3's test to exercise them.

- [ ] **Step 4: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add database/migrations/tenant/2026_06_07_000001_create_saving_scheme_categories_table.php database/migrations/tenant/2026_06_07_000002_create_saving_schemes_table.php
git commit -m "feat(saving-schemes): tenant migrations for schemes + categories"
```

---

### Task 3: Models + scopes (TDD)

**Files:**
- Create: `app/Models/SavingSchemeCategory.php`
- Create: `app/Models/SavingScheme.php`
- Create: `database/factories/SavingSchemeCategoryFactory.php`
- Create: `database/factories/SavingSchemeFactory.php`
- Test: `tests/Unit/Modules/SavingSchemes/SavingSchemeScopeTest.php`
- Test: `tests/Unit/Modules/SavingSchemes/SavingSchemePublishStateTest.php`

- [ ] **Step 1: Write the failing scope test.** Create `tests/Unit/Modules/SavingSchemes/SavingSchemeScopeTest.php`:

```php
<?php

namespace Tests\Unit\Modules\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SavingSchemeScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_public_visible_returns_only_published_active(): void
    {
        $cat = SavingSchemeCategory::factory()->create();

        $visible = SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'active']);
        SavingScheme::factory()->for($cat)->create(['is_published' => false, 'status' => 'active']); // unpublished
        SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'draft']);    // draft
        SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'closed']);   // closed

        $ids = SavingScheme::query()->publicVisible()->pluck('id');

        $this->assertEquals([$visible->id], $ids->all());
    }

    public function test_search_matches_en_and_ne(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $a = SavingScheme::factory()->for($cat)->create(['name_en' => 'Daily Saving', 'name_ne' => 'दैनिक बचत']);
        $b = SavingScheme::factory()->for($cat)->create(['name_en' => 'Fixed Deposit', 'name_ne' => 'मुद्दती बचत']);

        $this->assertEquals([$a->id], SavingScheme::query()->search('Daily')->pluck('id')->all());
        $this->assertEquals([$b->id], SavingScheme::query()->search('मुद्दती')->pluck('id')->all());
    }

    public function test_ordered_honours_sort_order(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $second = SavingScheme::factory()->for($cat)->create(['sort_order' => 20]);
        $first = SavingScheme::factory()->for($cat)->create(['sort_order' => 10]);

        $this->assertEquals([$first->id, $second->id], SavingScheme::query()->ordered()->pluck('id')->all());
    }
}
```

- [ ] **Step 2: Run it — expect failure** (models/factories don't exist).

Run: `php artisan test tests/Unit/Modules/SavingSchemes/SavingSchemeScopeTest.php`
Expected: FAIL — `Class "App\Models\SavingScheme" not found`.

- [ ] **Step 3: Create `SavingSchemeCategory` model.** Create `app/Models/SavingSchemeCategory.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingSchemeCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name_en', 'name_ne', 'description_en', 'description_ne', 'position', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    public function schemes(): HasMany
    {
        return $this->hasMany(SavingScheme::class)->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position');
    }
}
```

- [ ] **Step 4: Create `SavingScheme` model.** Create `app/Models/SavingScheme.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingScheme extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'saving_scheme_category_id',
        'name_en', 'name_ne',
        'interest_rate',
        'deposit_terms_en', 'deposit_terms_ne',
        'description_en', 'description_ne',
        'status', 'is_published', 'published_at', 'sort_order',
        'created_by_admin_id',
    ];

    protected $casts = [
        'interest_rate' => 'decimal:2',
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(SavingSchemeCategory::class, 'saving_scheme_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePublicVisible(Builder $query): Builder
    {
        return $query->published()->active();
    }

    public function scopeByCategory(Builder $query, int $categoryId): Builder
    {
        return $query->where('saving_scheme_category_id', $categoryId);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        return $query->whereRaw("CONCAT(COALESCE(name_en,''), ' ', COALESCE(name_ne,'')) LIKE ?", ["%{$term}%"]);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('id');
    }

    /**
     * Keep published_at in sync with the is_published flag.
     * Call before save when the publish toggle changes.
     */
    public function syncPublishState(): void
    {
        if ($this->is_published && $this->published_at === null) {
            $this->published_at = now();
        }
        if (! $this->is_published) {
            $this->published_at = null;
        }
    }
}
```

- [ ] **Step 5: Create factories.** Create `database/factories/SavingSchemeCategoryFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\SavingSchemeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavingSchemeCategoryFactory extends Factory
{
    protected $model = SavingSchemeCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->randomElement(['Regular', 'Compulsory', 'Fixed', 'Child', 'Recurring']);

        return [
            'name_en' => $name.' Saving',
            'name_ne' => $name.' बचत',
            'description_en' => null,
            'description_ne' => null,
            'position' => $this->faker->numberBetween(0, 50),
            'is_active' => true,
        ];
    }
}
```

Create `database/factories/SavingSchemeFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavingSchemeFactory extends Factory
{
    protected $model = SavingScheme::class;

    public function definition(): array
    {
        return [
            'saving_scheme_category_id' => SavingSchemeCategory::factory(),
            'name_en' => $this->faker->words(2, true),
            'name_ne' => 'बचत '.$this->faker->numberBetween(1, 999),
            'interest_rate' => $this->faker->randomFloat(2, 4, 14),
            'deposit_terms_en' => '5 years',
            'deposit_terms_ne' => '५ वर्ष',
            'description_en' => $this->faker->sentence(),
            'description_ne' => 'विवरण',
            'status' => 'active',
            'is_published' => true,
            'published_at' => now(),
            'sort_order' => $this->faker->numberBetween(0, 100),
            'created_by_admin_id' => null,
        ];
    }
}
```

- [ ] **Step 6: Run the scope test — expect PASS.**

Run: `php artisan test tests/Unit/Modules/SavingSchemes/SavingSchemeScopeTest.php`
Expected: PASS (3 tests).

- [ ] **Step 7: Write + run the publish-state test.** Create `tests/Unit/Modules/SavingSchemes/SavingSchemePublishStateTest.php`:

```php
<?php

namespace Tests\Unit\Modules\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SavingSchemePublishStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_publishing_sets_published_at(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create([
            'is_published' => false,
            'published_at' => null,
        ]);

        $scheme->is_published = true;
        $scheme->syncPublishState();

        $this->assertNotNull($scheme->published_at);
    }

    public function test_unpublishing_clears_published_at(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create([
            'is_published' => true,
            'published_at' => now(),
        ]);

        $scheme->is_published = false;
        $scheme->syncPublishState();

        $this->assertNull($scheme->published_at);
    }
}
```

Run: `php artisan test tests/Unit/Modules/SavingSchemes/SavingSchemePublishStateTest.php`
Expected: PASS (2 tests).

- [ ] **Step 8: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Models/SavingScheme.php app/Models/SavingSchemeCategory.php database/factories/SavingSchemeFactory.php database/factories/SavingSchemeCategoryFactory.php tests/Unit/Modules/SavingSchemes/
git commit -m "feat(saving-schemes): models, scopes, factories + unit tests"
```

---

## Phase 2 — Admin UI (Livewire) + nav + lang

### Task 4: Language files

**Files:**
- Create: `lang/en/saving_schemes.php`, `lang/ne/saving_schemes.php`
- Modify: `lang/en/nav.php`, `lang/ne/nav.php`

- [ ] **Step 1: Create `lang/en/saving_schemes.php`:**

```php
<?php

return [
    'title' => 'Saving Schemes',
    'schemes' => 'Schemes',
    'categories' => 'Categories',
    'create_scheme' => 'New Scheme',
    'edit_scheme' => 'Edit Scheme',
    'create_category' => 'New Category',
    'edit_category' => 'Edit Category',
    'fields' => [
        'name_en' => 'Name (English)',
        'name_ne' => 'Name (Nepali)',
        'category' => 'Category / Type',
        'interest_rate' => 'Interest Rate (%)',
        'deposit_terms_en' => 'Deposit Duration (English)',
        'deposit_terms_ne' => 'Deposit Duration (Nepali) — पुगिकरण अवधि',
        'description_en' => 'Description (English)',
        'description_ne' => 'Description (Nepali)',
        'status' => 'Status',
        'is_published' => 'Published',
        'sort_order' => 'Sort Order',
        'position' => 'Position',
        'is_active' => 'Active',
    ],
    'status' => [
        'draft' => 'Draft',
        'active' => 'Active',
        'closed' => 'Closed',
    ],
    'category_in_use' => 'This category is used by :count scheme(s). Reassign or delete them first.',
    'public' => [
        'heading' => 'Saving Schemes',
        'all' => 'All',
        'interest_rate' => 'Interest Rate',
        'deposit_duration' => 'Deposit Duration',
        'empty' => 'No saving schemes available right now.',
    ],
];
```

- [ ] **Step 2: Create `lang/ne/saving_schemes.php`** (same keys, Nepali values):

```php
<?php

return [
    'title' => 'बचत योजनाहरू',
    'schemes' => 'योजनाहरू',
    'categories' => 'किसिमहरू',
    'create_scheme' => 'नयाँ योजना',
    'edit_scheme' => 'योजना सम्पादन',
    'create_category' => 'नयाँ किसिम',
    'edit_category' => 'किसिम सम्पादन',
    'fields' => [
        'name_en' => 'नाम (अंग्रेजी)',
        'name_ne' => 'नाम (नेपाली)',
        'category' => 'किसिम / प्रकार',
        'interest_rate' => 'ब्याजदर (%)',
        'deposit_terms_en' => 'जम्मा अवधि (अंग्रेजी)',
        'deposit_terms_ne' => 'जम्मा अवधि (नेपाली) — पुगिकरण अवधि',
        'description_en' => 'विवरण (अंग्रेजी)',
        'description_ne' => 'विवरण (नेपाली)',
        'status' => 'स्थिति',
        'is_published' => 'प्रकाशित',
        'sort_order' => 'क्रम',
        'position' => 'स्थान',
        'is_active' => 'सक्रिय',
    ],
    'status' => [
        'draft' => 'मस्यौदा',
        'active' => 'सक्रिय',
        'closed' => 'बन्द',
    ],
    'category_in_use' => 'यो किसिम :count योजनामा प्रयोग भएको छ। पहिले ती हटाउनुहोस् वा अर्को किसिममा सार्नुहोस्।',
    'public' => [
        'heading' => 'बचत योजनाहरू',
        'all' => 'सबै',
        'interest_rate' => 'ब्याजदर',
        'deposit_duration' => 'जम्मा अवधि',
        'empty' => 'अहिले कुनै बचत योजना उपलब्ध छैन।',
    ],
];
```

- [ ] **Step 3: Add nav keys.** Open `lang/en/nav.php`, find the `admin` sub-array (where `loans_dashboard` etc. live), and add:

```php
        'saving_schemes' => 'Saving Schemes',
        'saving_schemes_list' => 'Schemes',
        'saving_scheme_categories' => 'Categories',
```

Do the same in `lang/ne/nav.php`:

```php
        'saving_schemes' => 'बचत योजनाहरू',
        'saving_schemes_list' => 'योजनाहरू',
        'saving_scheme_categories' => 'किसिमहरू',
```

> NOTE: open both `nav.php` files and place these inside whatever array key the existing `loans_*` nav strings live under (likely `'admin' => [ ... ]`). Match the existing nesting exactly.

- [ ] **Step 4: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add lang/en/saving_schemes.php lang/ne/saving_schemes.php lang/en/nav.php lang/ne/nav.php
git commit -m "feat(saving-schemes): EN/NE language strings + nav labels"
```

---

### Task 5: Admin tabbed host page (TDD)

**Files:**
- Create: `app/Livewire/Admin/SavingSchemes/SavingSchemesPage.php`
- Create: `resources/views/livewire/admin/saving-schemes/saving-schemes-page.blade.php`
- Test: `tests/Feature/Modules/SavingSchemes/AdminPageTest.php`

Mirror `app/Livewire/Admin/Professionals/ProfessionalsPage.php` + its blade. The tabs are `schemes` (default) and `categories`.

- [ ] **Step 1: Write the failing host test.** Create `tests/Feature/Modules/SavingSchemes/AdminPageTest.php`:

```php
<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemesPage;
use App\Models\AdminUser;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_default_tab_is_schemes(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)->assertSet('tab', 'schemes');
    }

    public function test_switch_tab_to_categories(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)
            ->call('switchTab', 'categories')
            ->assertSet('tab', 'categories');
    }

    public function test_invalid_tab_ignored(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);

        Livewire::test(SavingSchemesPage::class)
            ->call('switchTab', 'nope')
            ->assertSet('tab', 'schemes');
    }

    public function test_admin_without_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new SavingSchemesPage;
        try {
            $component->mount(null);
            $this->fail('Expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run — expect failure** (`SavingSchemesPage` missing).

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminPageTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Create the host component.** Create `app/Livewire/Admin/SavingSchemes/SavingSchemesPage.php`:

```php
<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SavingSchemesPage extends Component
{
    #[Url]
    public string $tab = 'schemes';

    private const TABS = ['schemes', 'categories'];

    public function mount(?string $tab = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.view'), 403);

        if ($tab !== null && in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'schemes';
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-schemes-page')
            ->layout('layouts.dashboard', ['title' => __('saving_schemes.title')]);
    }
}
```

> Open `ProfessionalsPage.php` and confirm the `PermissionHelper` import path + `->layout(...)` signature match this codebase; adapt if the project uses a different layout helper.

- [ ] **Step 4: Create the host blade.** Create `resources/views/livewire/admin/saving-schemes/saving-schemes-page.blade.php`. Mirror `professionals-page.blade.php`. Skeleton:

```blade
<div>
    <div class="mb-6 flex items-center gap-2 border-b border-border">
        <button type="button" wire:click="switchTab('schemes')"
            class="px-4 py-2 text-sm {{ $tab === 'schemes' ? 'border-b-2 border-brand-primary text-text font-medium' : 'text-text-muted' }}">
            {{ __('saving_schemes.schemes') }}
        </button>
        <button type="button" wire:click="switchTab('categories')"
            class="px-4 py-2 text-sm {{ $tab === 'categories' ? 'border-b-2 border-brand-primary text-text font-medium' : 'text-text-muted' }}">
            {{ __('saving_schemes.categories') }}
        </button>
    </div>

    @if ($tab === 'schemes')
        @livewire(\App\Livewire\Admin\SavingSchemes\SavingSchemeTable::class, key: 'scheme-list')
    @else
        @livewire(\App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryTable::class, key: 'scheme-categories')
    @endif
</div>
```

> Use the same theme tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`) and sharp edges as the professionals blade. No `dark:` variants.

- [ ] **Step 5: Run — expect failure** (child table components don't exist yet → Livewire error). This is expected; Tasks 6–7 add them. Temporarily, to make THIS test green in isolation, the host blade's `@livewire(...)` lines will fail. Instead, verify only the host logic now by asserting the component mounts without rendering children:

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminPageTest.php`
Expected: the 4 tests assert `tab` state + 403; they call `switchTab`/`mount` which do not require the child render. If Livewire's full `->assertSet()` triggers a render that needs the children, create minimal placeholder child components first (Task 6 Step 3 / Task 7 Step 3) before re-running. Recommended order: implement Task 6 + Task 7 component classes, THEN re-run this test.

- [ ] **Step 6: Commit** (after Tasks 6–7 make children exist and this test passes).

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/Admin/SavingSchemes/SavingSchemesPage.php resources/views/livewire/admin/saving-schemes/saving-schemes-page.blade.php tests/Feature/Modules/SavingSchemes/AdminPageTest.php
git commit -m "feat(saving-schemes): admin tabbed host page + test"
```

---

### Task 6: Scheme table + form components (TDD)

**Files:**
- Create: `app/Livewire/Admin/SavingSchemes/SavingSchemeTable.php`
- Create: `app/Livewire/Admin/SavingSchemes/SavingSchemeForm.php`
- Create: `resources/views/livewire/admin/saving-schemes/saving-scheme-table.blade.php`
- Create: `resources/views/livewire/admin/saving-schemes/saving-scheme-form.blade.php`
- Test: `tests/Feature/Modules/SavingSchemes/AdminSchemeCrudTest.php`

- [ ] **Step 1: Write the failing CRUD test.** Create `tests/Feature/Modules/SavingSchemes/AdminSchemeCrudTest.php`:

```php
<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemeForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemeTable;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminSchemeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_persists_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);
        $cat = SavingSchemeCategory::factory()->create();

        Livewire::test(SavingSchemeForm::class)
            ->set('saving_scheme_category_id', $cat->id)
            ->set('name_en', 'Daily Saving')
            ->set('name_ne', 'दैनिक बचत')
            ->set('interest_rate', '8.5')
            ->set('deposit_terms_en', '5 years')
            ->set('deposit_terms_ne', '५ वर्ष')
            ->set('status', 'active')
            ->set('is_published', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_schemes', [
            'name_en' => 'Daily Saving', 'name_ne' => 'दैनिक बचत', 'is_published' => true,
        ]);
        $scheme = SavingScheme::first();
        $this->assertNotNull($scheme->published_at);
    }

    public function test_validation_requires_name_and_category(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);

        Livewire::test(SavingSchemeForm::class)
            ->set('name_en', '')
            ->call('save')
            ->assertHasErrors(['name_en', 'saving_scheme_category_id']);
    }

    public function test_edit_updates_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.update']);
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create(['name_en' => 'Old']);

        Livewire::test(SavingSchemeForm::class, ['schemeId' => $scheme->id])
            ->assertSet('name_en', 'Old')
            ->set('name_en', 'New')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_schemes', ['id' => $scheme->id, 'name_en' => 'New']);
    }

    public function test_table_filters_by_status_and_search(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);
        $cat = SavingSchemeCategory::factory()->create();
        SavingScheme::factory()->for($cat)->create(['name_en' => 'Findable', 'status' => 'active']);
        SavingScheme::factory()->for($cat)->create(['name_en' => 'Hidden', 'status' => 'closed']);

        Livewire::test(SavingSchemeTable::class)
            ->set('search', 'Findable')
            ->assertSee('Findable')
            ->assertDontSee('Hidden');
    }

    public function test_delete_removes_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create();

        Livewire::test(SavingSchemeTable::class)
            ->call('delete', $scheme->id);

        $this->assertSoftDeleted('saving_schemes', ['id' => $scheme->id]);
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run — expect failure.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminSchemeCrudTest.php`
Expected: FAIL — `SavingSchemeForm`/`SavingSchemeTable` not found.

- [ ] **Step 3: Create `SavingSchemeTable`.** Create `app/Livewire/Admin/SavingSchemes/SavingSchemeTable.php`:

```php
<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SavingSchemeTable extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'cat', except: '')]
    public ?int $categoryId = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.view'), 403);
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    public function delete(int $id): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.delete'), 403);
        SavingScheme::query()->whereKey($id)->first()?->delete();
        session()->flash('saving_schemes_status', __('saving_schemes.schemes').' ✓');
    }

    public function render(): View
    {
        $query = SavingScheme::query()->with('category')->ordered();

        if ($this->search !== '') {
            $query->search($this->search);
        }
        if ($this->status !== '') {
            $query->where('status', $this->status);
        }
        if ($this->categoryId) {
            $query->byCategory($this->categoryId);
        }

        return view('livewire.admin.saving-schemes.saving-scheme-table', [
            'schemes' => $query->paginate(20),
            'categories' => SavingSchemeCategory::query()->active()->get(),
        ]);
    }
}
```

- [ ] **Step 4: Create `SavingSchemeForm`** (create + edit). Create `app/Livewire/Admin/SavingSchemes/SavingSchemeForm.php`:

```php
<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Component;

class SavingSchemeForm extends Component
{
    public ?int $schemeId = null;

    public ?int $saving_scheme_category_id = null;
    public string $name_en = '';
    public string $name_ne = '';
    public ?string $interest_rate = null;
    public ?string $deposit_terms_en = null;
    public ?string $deposit_terms_ne = null;
    public ?string $description_en = null;
    public ?string $description_ne = null;
    public string $status = 'active';
    public bool $is_published = false;
    public int $sort_order = 0;

    public function mount(?int $schemeId = null): void
    {
        $admin = auth('admin')->user();
        $this->schemeId = $schemeId;

        if ($schemeId) {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.update'), 403);
            $scheme = SavingScheme::query()->findOrFail($schemeId);
            $this->fill($scheme->only([
                'saving_scheme_category_id', 'name_en', 'name_ne', 'interest_rate',
                'deposit_terms_en', 'deposit_terms_ne', 'description_en', 'description_ne',
                'status', 'is_published', 'sort_order',
            ]));
        } else {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.create'), 403);
        }
    }

    protected function rules(): array
    {
        return [
            'saving_scheme_category_id' => ['required', 'integer', 'exists:saving_scheme_categories,id'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['required', 'string', 'max:200'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'deposit_terms_en' => ['nullable', 'string', 'max:2000'],
            'deposit_terms_ne' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ne' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:draft,active,closed'],
            'is_published' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
        ];
    }

    public function save(): void
    {
        $data = $this->validate();

        $scheme = $this->schemeId
            ? SavingScheme::query()->findOrFail($this->schemeId)
            : new SavingScheme(['created_by_admin_id' => auth('admin')->id()]);

        $scheme->fill($data);
        $scheme->syncPublishState();
        $scheme->save();

        session()->flash('saving_schemes_status', __('saving_schemes.title').' ✓');
        $this->redirectRoute('admin.saving-schemes.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-scheme-form', [
            'categories' => SavingSchemeCategory::query()->active()->get(),
        ])->layout('layouts.dashboard', ['title' => $this->schemeId ? __('saving_schemes.edit_scheme') : __('saving_schemes.create_scheme')]);
    }
}
```

- [ ] **Step 5: Create the table blade.** Create `resources/views/livewire/admin/saving-schemes/saving-scheme-table.blade.php`. Mirror the professionals table blade. Must include: a search input `wire:model.live.debounce.300ms="search"`, a status `<select wire:model.live="status">`, a category `<select wire:model.live="categoryId">`, a "New Scheme" link to `route('admin.saving-schemes.create')` (shown when admin has create permission), and a table listing `name_en`/`name_ne`, category name, `interest_rate`, status, published badge, with Edit (`route('admin.saving-schemes.edit', $scheme)`) + Delete (`wire:click="delete({{ $scheme->id }})" wire:confirm="..."`) actions, plus `{{ $schemes->links() }}`. Use theme tokens. Skeleton:

```blade
<div>
    @if (session('saving_schemes_status'))
        <div class="mb-3 text-sm text-text-muted">{{ session('saving_schemes_status') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <input type="text" wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search') }}" class="border border-border px-3 py-2 text-sm">
        <select wire:model.live="status" class="border border-border px-3 py-2 text-sm">
            <option value="">{{ __('saving_schemes.public.all') }}</option>
            <option value="draft">{{ __('saving_schemes.status.draft') }}</option>
            <option value="active">{{ __('saving_schemes.status.active') }}</option>
            <option value="closed">{{ __('saving_schemes.status.closed') }}</option>
        </select>
        <select wire:model.live="categoryId" class="border border-border px-3 py-2 text-sm">
            <option value="">{{ __('saving_schemes.public.all') }}</option>
            @foreach ($categories as $c)
                <option value="{{ $c->id }}">{{ $c->name_en }} / {{ $c->name_ne }}</option>
            @endforeach
        </select>
        @can('saving_schemes.create')
            <a href="{{ route('admin.saving-schemes.create') }}" class="ml-auto bg-brand-primary px-3 py-2 text-sm text-white">
                {{ __('saving_schemes.create_scheme') }}
            </a>
        @endcan
    </div>

    <table class="w-full text-sm">
        <thead class="text-left text-text-muted">
            <tr>
                <th class="py-2">{{ __('saving_schemes.fields.name_en') }}</th>
                <th>{{ __('saving_schemes.fields.category') }}</th>
                <th>{{ __('saving_schemes.fields.interest_rate') }}</th>
                <th>{{ __('saving_schemes.fields.status') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schemes as $scheme)
                <tr class="border-t border-border">
                    <td class="py-2 text-text">{{ $scheme->name_en }}<div class="text-text-muted">{{ $scheme->name_ne }}</div></td>
                    <td class="text-text-muted">{{ $scheme->category?->name_en }}</td>
                    <td class="text-text">{{ $scheme->interest_rate }}%</td>
                    <td class="text-text-muted">{{ __('saving_schemes.status.'.$scheme->status) }}</td>
                    <td class="text-right">
                        <a href="{{ route('admin.saving-schemes.edit', $scheme) }}" class="text-brand-primary">{{ __('Edit') }}</a>
                        @can('saving_schemes.delete')
                            <button type="button" class="ml-3 text-red-600"
                                wire:click="delete({{ $scheme->id }})"
                                wire:confirm="{{ __('Delete this scheme?') }}">{{ __('Delete') }}</button>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-4 text-text-muted">{{ __('saving_schemes.public.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="mt-4">{{ $schemes->links() }}</div>
</div>
```

> The `@can('saving_schemes.create')` Blade directive must resolve against the admin guard's permission gate. Confirm the project registers admin permissions as Gates (open a professionals blade — if it uses a different check like `@if(PermissionHelper::adminCan(...))`, use that form instead).

- [ ] **Step 6: Create the form blade.** Create `resources/views/livewire/admin/saving-schemes/saving-scheme-form.blade.php` with bilingual side-by-side inputs. Skeleton:

```blade
<div>
    <form wire:submit="save" class="max-w-3xl space-y-4">
        <div>
            <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.category') }}</label>
            <select wire:model="saving_scheme_category_id" class="w-full border border-border px-3 py-2">
                <option value="">—</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name_en }} / {{ $c->name_ne }}</option>
                @endforeach
            </select>
            @error('saving_scheme_category_id') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_en') }}</label>
                <input type="text" wire:model="name_en" class="w-full border border-border px-3 py-2">
                @error('name_en') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.name_ne') }}</label>
                <input type="text" wire:model="name_ne" class="w-full border border-border px-3 py-2">
                @error('name_ne') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        </div>

        <div>
            <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.interest_rate') }}</label>
            <input type="number" step="0.01" min="0" max="100" wire:model="interest_rate" class="w-40 border border-border px-3 py-2">
            @error('interest_rate') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.deposit_terms_en') }}</label>
                <textarea wire:model="deposit_terms_en" rows="2" class="w-full border border-border px-3 py-2"></textarea>
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.deposit_terms_ne') }}</label>
                <textarea wire:model="deposit_terms_ne" rows="2" class="w-full border border-border px-3 py-2"></textarea>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_en') }}</label>
                <textarea wire:model="description_en" rows="4" class="w-full border border-border px-3 py-2"></textarea>
            </div>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.description_ne') }}</label>
                <textarea wire:model="description_ne" rows="4" class="w-full border border-border px-3 py-2"></textarea>
            </div>
        </div>

        <div class="flex items-center gap-4">
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.status') }}</label>
                <select wire:model="status" class="border border-border px-3 py-2">
                    <option value="draft">{{ __('saving_schemes.status.draft') }}</option>
                    <option value="active">{{ __('saving_schemes.status.active') }}</option>
                    <option value="closed">{{ __('saving_schemes.status.closed') }}</option>
                </select>
            </div>
            <label class="mt-5 flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="is_published"> {{ __('saving_schemes.fields.is_published') }}
            </label>
            <div>
                <label class="block text-sm text-text-muted">{{ __('saving_schemes.fields.sort_order') }}</label>
                <input type="number" min="0" wire:model="sort_order" class="w-24 border border-border px-3 py-2">
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="bg-brand-primary px-4 py-2 text-white">{{ __('Save') }}</button>
            <a href="{{ route('admin.saving-schemes.index') }}" class="px-4 py-2 text-text-muted">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
```

- [ ] **Step 7: Run the CRUD test — expect PASS.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminSchemeCrudTest.php`
Expected: PASS (5 tests). If `@can` fails to resolve, switch to `PermissionHelper::adminCan` checks in the blade and re-run.

- [ ] **Step 8: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/Admin/SavingSchemes/SavingSchemeTable.php app/Livewire/Admin/SavingSchemes/SavingSchemeForm.php resources/views/livewire/admin/saving-schemes/saving-scheme-table.blade.php resources/views/livewire/admin/saving-schemes/saving-scheme-form.blade.php tests/Feature/Modules/SavingSchemes/AdminSchemeCrudTest.php
git commit -m "feat(saving-schemes): admin scheme table + form CRUD + tests"
```

---

### Task 7: Category table + form components (TDD)

**Files:**
- Create: `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryTable.php`
- Create: `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryForm.php`
- Create: `resources/views/livewire/admin/saving-schemes/saving-scheme-category-table.blade.php`
- Create: `resources/views/livewire/admin/saving-schemes/saving-scheme-category-form.blade.php`
- Test: `tests/Feature/Modules/SavingSchemes/AdminCategoryCrudTest.php`

- [ ] **Step 1: Write the failing test.** Create `tests/Feature/Modules/SavingSchemes/AdminCategoryCrudTest.php`:

```php
<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryTable;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminCategoryCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_category(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);

        Livewire::test(SavingSchemeCategoryForm::class)
            ->set('name_en', 'Fixed')
            ->set('name_ne', 'मुद्दती')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_scheme_categories', ['name_en' => 'Fixed', 'name_ne' => 'मुद्दती']);
    }

    public function test_delete_category_with_schemes_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $cat = SavingSchemeCategory::factory()->create();
        SavingScheme::factory()->for($cat)->create();

        Livewire::test(SavingSchemeCategoryTable::class)
            ->call('delete', $cat->id);

        $this->assertDatabaseHas('saving_scheme_categories', ['id' => $cat->id]); // not deleted
    }

    public function test_delete_empty_category_succeeds(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $cat = SavingSchemeCategory::factory()->create();

        Livewire::test(SavingSchemeCategoryTable::class)
            ->call('delete', $cat->id);

        $this->assertDatabaseMissing('saving_scheme_categories', ['id' => $cat->id]);
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run — expect failure.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminCategoryCrudTest.php`
Expected: FAIL — components missing.

- [ ] **Step 3: Create `SavingSchemeCategoryTable`.** Create `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryTable.php`:

```php
<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Component;

class SavingSchemeCategoryTable extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.view'), 403);
    }

    public function delete(int $id): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.delete'), 403);

        $category = SavingSchemeCategory::query()->withCount('schemes')->find($id);
        if (! $category) {
            return;
        }
        if ($category->schemes_count > 0) {
            session()->flash('saving_schemes_error', __('saving_schemes.category_in_use', ['count' => $category->schemes_count]));

            return;
        }
        $category->delete();
        session()->flash('saving_schemes_status', __('saving_schemes.categories').' ✓');
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-scheme-category-table', [
            'categories' => SavingSchemeCategory::query()->withCount('schemes')->orderBy('position')->get(),
        ]);
    }
}
```

- [ ] **Step 4: Create `SavingSchemeCategoryForm`.** Create `app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryForm.php`:

```php
<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Component;

class SavingSchemeCategoryForm extends Component
{
    public ?int $categoryId = null;
    public string $name_en = '';
    public string $name_ne = '';
    public ?string $description_en = null;
    public ?string $description_ne = null;
    public int $position = 0;
    public bool $is_active = true;

    public function mount(?int $categoryId = null): void
    {
        $admin = auth('admin')->user();
        $this->categoryId = $categoryId;

        if ($categoryId) {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.update'), 403);
            $cat = SavingSchemeCategory::query()->findOrFail($categoryId);
            $this->fill($cat->only(['name_en', 'name_ne', 'description_en', 'description_ne', 'position', 'is_active']));
        } else {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.create'), 403);
        }
    }

    protected function rules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:150'],
            'name_ne' => ['required', 'string', 'max:150'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_ne' => ['nullable', 'string', 'max:2000'],
            'position' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    public function save(): void
    {
        $data = $this->validate();

        $cat = $this->categoryId
            ? SavingSchemeCategory::query()->findOrFail($this->categoryId)
            : new SavingSchemeCategory;
        $cat->fill($data)->save();

        session()->flash('saving_schemes_status', __('saving_schemes.categories').' ✓');
        $this->redirectRoute('admin.saving-schemes.categories.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-scheme-category-form')
            ->layout('layouts.dashboard', ['title' => $this->categoryId ? __('saving_schemes.edit_category') : __('saving_schemes.create_category')]);
    }
}
```

- [ ] **Step 5: Create the category table + form blades.** Create `resources/views/livewire/admin/saving-schemes/saving-scheme-category-table.blade.php` (list name_en/name_ne, schemes_count, position, active badge; "New Category" link to `route('admin.saving-schemes.categories.create')`; Edit link to `route('admin.saving-schemes.categories.edit', $category)`; Delete via `wire:click="delete(...)"`; show `session('saving_schemes_error')` if present). Create `resources/views/livewire/admin/saving-schemes/saving-scheme-category-form.blade.php` (bilingual name + description, position number, is_active checkbox, Save/Cancel). Mirror the scheme blades above for styling. Skeleton for the table's error banner:

```blade
<div>
    @if (session('saving_schemes_error'))
        <div class="mb-3 border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('saving_schemes_error') }}</div>
    @endif
    {{-- ...table + New Category link... --}}
</div>
```

- [ ] **Step 6: Run the category test — expect PASS.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminCategoryCrudTest.php`
Expected: PASS (3 tests).

- [ ] **Step 7: Re-run the host page test from Task 5 — now children exist, expect PASS.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/AdminPageTest.php`
Expected: PASS (4 tests).

- [ ] **Step 8: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryTable.php app/Livewire/Admin/SavingSchemes/SavingSchemeCategoryForm.php resources/views/livewire/admin/saving-schemes/saving-scheme-category-table.blade.php resources/views/livewire/admin/saving-schemes/saving-scheme-category-form.blade.php tests/Feature/Modules/SavingSchemes/AdminCategoryCrudTest.php
git commit -m "feat(saving-schemes): admin category CRUD with in-use guard + tests"
```

---

### Task 8: Admin routes + sidebar nav

**Files:**
- Modify: `routes/tenant-web.php`
- Modify: `resources/views/layouts/dashboard.blade.php`

- [ ] **Step 1: Register admin routes.** In `routes/tenant-web.php`, locate the professionals admin block (~line 481) and add an analogous block (place it near the other module admin blocks, inside the same admin route group/middleware stack the professionals block uses):

```php
    Route::middleware('module:saving_schemes')
        ->prefix('admin/saving-schemes')
        ->name('admin.saving-schemes.')
        ->group(function (): void {
            Route::get('/create', \App\Livewire\Admin\SavingSchemes\SavingSchemeForm::class)
                ->name('create')->middleware('admin.permission:saving_schemes.create');
            Route::get('/{schemeId}/edit', \App\Livewire\Admin\SavingSchemes\SavingSchemeForm::class)
                ->name('edit')->whereNumber('schemeId')->middleware('admin.permission:saving_schemes.update');

            Route::get('/categories/create', \App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryForm::class)
                ->name('categories.create')->middleware('admin.permission:saving_schemes.create');
            Route::get('/categories/{categoryId}/edit', \App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryForm::class)
                ->name('categories.edit')->whereNumber('categoryId')->middleware('admin.permission:saving_schemes.update');
            Route::get('/categories', \App\Livewire\Admin\SavingSchemes\SavingSchemesPage::class)
                ->name('categories.index')->middleware('admin.permission:saving_schemes.view')
                ->defaults('tab', 'categories');

            Route::get('/{tab?}', \App\Livewire\Admin\SavingSchemes\SavingSchemesPage::class)
                ->where('tab', 'schemes|categories')
                ->name('index')->middleware('admin.permission:saving_schemes.view');
        });
```

> IMPORTANT route ordering: the `/{tab?}` catch-all is defined LAST and constrained to `schemes|categories`, so `/create`, `/{id}/edit`, `/categories/...` match their specific routes first. The Livewire route-model param `schemeId`/`categoryId` is passed to the component `mount(?int $schemeId)` / `mount(?int $categoryId)` automatically by name.

- [ ] **Step 2: Add the sidebar nav group.** In `resources/views/layouts/dashboard.blade.php`, find the `if ($modules['loans'] ?? false) { ... }` block (~line 259) and add after it:

```php
                if ($modules['saving_schemes'] ?? false) {
                    $rawGroups[] = [
                        'title' => __('nav.admin.saving_schemes'),
                        'icon' => 'nav-admin-saving-schemes',
                        'items' => [
                            ['label' => __('nav.admin.saving_schemes_list'), 'route' => 'admin.saving-schemes.index', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-schemes'],
                            ['label' => __('nav.admin.saving_scheme_categories'), 'route' => 'admin.saving-schemes.categories.index', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-schemes'],
                        ],
                    ];
                }
```

> The `'icon' => 'nav-admin-saving-schemes'` references an icon component name. If that icon asset doesn't exist, reuse an existing one (e.g. `'nav-admin-loans'` or a generic `'bank'`) — open `resources/views/components/icon.blade.php` to see available names. Don't invent an icon that 404s.

- [ ] **Step 3: Verify routes register without error.**

Run: `php artisan route:list --name=saving-schemes --columns=Method,URI,Name,Middleware`
Expected: 6 admin routes listed (create, edit, categories.create, categories.edit, categories.index, index) with `module:saving_schemes` + `admin.permission:*` middleware.

- [ ] **Step 4: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add routes/tenant-web.php resources/views/layouts/dashboard.blade.php
git commit -m "feat(saving-schemes): admin routes + sidebar nav group"
```

---

## Phase 3 — Public API + public site + docs

### Task 9: Public REST API (TDD, controller-level)

**Files:**
- Create: `app/Http/Resources/SavingSchemeResource.php`
- Create: `app/Http/Resources/SavingSchemeCategoryResource.php`
- Create: `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeController.php`
- Create: `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeCategoryController.php`
- Modify: `routes/tenant-api.php`
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Modules/SavingSchemes/ApiSavingSchemeTest.php`

> Per project memory, tenant `/api/v1/*` HTTP tests 404 without tenant context. To keep tests reliable, this task tests the **controllers directly** (instantiate + call `index`/`show` with a `Request`), which exercises scopes, envelope, and resource shape without routing.

- [ ] **Step 1: Write the failing API test.** Create `tests/Feature/Modules/SavingSchemes/ApiSavingSchemeTest.php`:

```php
<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeCategoryController;
use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeController;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiSavingSchemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_index_returns_only_public_visible_with_envelope(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $visible = SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Public One']);
        SavingScheme::factory()->for($cat)->create(['is_published' => false, 'status' => 'active']);
        SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'draft']);

        $response = (new ApiSavingSchemeController)->index(new Request);
        $payload = $response->getData(true);

        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('items', $payload['data']);
        $this->assertArrayHasKey('meta', $payload);
        $this->assertNull($payload['error']);
        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame($visible->id, $payload['data']['items'][0]['id']);
        $this->assertSame('Public One', $payload['data']['items'][0]['name_en']);
        $this->assertArrayHasKey('next_cursor', $payload['meta']);
    }

    public function test_index_filters_by_category_and_q(): void
    {
        $catA = SavingSchemeCategory::factory()->create();
        $catB = SavingSchemeCategory::factory()->create();
        $a = SavingScheme::factory()->for($catA)->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Alpha']);
        SavingScheme::factory()->for($catB)->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Beta']);

        $byCat = (new ApiSavingSchemeController)->index(Request::create('/', 'GET', ['category' => $catA->id]))->getData(true);
        $this->assertSame([$a->id], array_column($byCat['data']['items'], 'id'));

        $byQ = (new ApiSavingSchemeController)->index(Request::create('/', 'GET', ['q' => 'Alpha']))->getData(true);
        $this->assertSame([$a->id], array_column($byQ['data']['items'], 'id'));
    }

    public function test_show_returns_scheme_with_category(): void
    {
        $cat = SavingSchemeCategory::factory()->create(['name_en' => 'Fixed']);
        $scheme = SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'active']);

        $payload = (new ApiSavingSchemeController)->show($scheme->id)->getData(true);

        $this->assertSame($scheme->id, $payload['data']['id']);
        $this->assertSame('Fixed', $payload['data']['category']['name_en']);
    }

    public function test_show_404_when_not_public(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create(['is_published' => false]);

        $this->expectException(NotFoundHttpException::class);
        (new ApiSavingSchemeController)->show($scheme->id);
    }

    public function test_categories_index_returns_active_only(): void
    {
        $active = SavingSchemeCategory::factory()->create(['is_active' => true, 'name_en' => 'Active Cat']);
        SavingSchemeCategory::factory()->create(['is_active' => false]);

        $payload = (new ApiSavingSchemeCategoryController)->index()->getData(true);

        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame($active->id, $payload['data']['items'][0]['id']);
    }
}
```

- [ ] **Step 2: Run — expect failure.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/ApiSavingSchemeTest.php`
Expected: FAIL — controllers/resources missing.

- [ ] **Step 3: Create the resources.** Create `app/Http/Resources/SavingSchemeResource.php`:

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingSchemeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name_en' => $this->category->name_en,
                'name_ne' => $this->category->name_ne,
            ]),
            'interest_rate' => (float) $this->interest_rate,
            'deposit_terms_en' => $this->deposit_terms_en,
            'deposit_terms_ne' => $this->deposit_terms_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
            'status' => $this->status,
        ];
    }
}
```

Create `app/Http/Resources/SavingSchemeCategoryResource.php`:

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingSchemeCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
        ];
    }
}
```

- [ ] **Step 4: Create the scheme controller.** Create `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\SavingSchemes;

use App\Http\Controllers\Controller;
use App\Http\Resources\SavingSchemeResource;
use App\Models\SavingScheme;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiSavingSchemeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 20), 1), 50);

        $query = SavingScheme::query()
            ->publicVisible()
            ->with('category')
            ->ordered();

        if ($cat = $request->query('category')) {
            $query->byCategory((int) $cat);
        }
        if ($q = $request->query('q')) {
            $query->search((string) $q);
        }

        $cursor = $query->cursorPaginate($limit);

        return ApiResponse::success(
            ['items' => SavingSchemeResource::collection($cursor->items())->resolve()],
            ['next_cursor' => $cursor->nextCursor()?->encode(), 'prev_cursor' => $cursor->previousCursor()?->encode()]
        );
    }

    public function show(int $id): JsonResponse
    {
        $scheme = SavingScheme::query()
            ->publicVisible()
            ->with('category')
            ->findOrFail($id);

        return ApiResponse::success((new SavingSchemeResource($scheme))->resolve(request()));
    }
}
```

- [ ] **Step 5: Create the category controller.** Create `app/Http/Controllers/Api/V1/SavingSchemes/ApiSavingSchemeCategoryController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\SavingSchemes;

use App\Http\Controllers\Controller;
use App\Http\Resources\SavingSchemeCategoryResource;
use App\Models\SavingSchemeCategory;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApiSavingSchemeCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = SavingSchemeCategory::query()->active()->get();

        return ApiResponse::success([
            'items' => SavingSchemeCategoryResource::collection($categories)->resolve(),
        ]);
    }
}
```

- [ ] **Step 6: Run the API test — expect PASS.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/ApiSavingSchemeTest.php`
Expected: PASS (5 tests).

- [ ] **Step 7: Register the API routes.** In `routes/tenant-api.php`, near the professionals public block (~line 204), add:

```php
        Route::middleware('module:saving_schemes')->group(function (): void {
            Route::get('saving-scheme-categories', [\App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeCategoryController::class, 'index']);
            Route::get('saving-schemes', [\App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeController::class, 'index']);
            Route::get('saving-schemes/{id}', [\App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeController::class, 'show'])->whereNumber('id');
        });
```

- [ ] **Step 8: Sync the API tester catalog (NON-NEGOTIABLE).** In `database/seeders/ApiEndpointDescriptionsSeeder.php`, add three entries to the endpoints array (match the existing array element shape — open the file and copy a neighbouring entry's structure exactly). Content:

```php
['method' => 'GET', 'uri' => 'api/v1/saving-schemes',
    'description' => "## List saving schemes\n\nPublic list of published, active saving schemes. No auth. Module-gated: `saving_schemes`.\n\n**Query:** `category` (id), `q` (name search en/ne), `limit` (1–50, default 20).\n\n**Response:** `{ data: { items: [SavingScheme] }, meta: { next_cursor, prev_cursor }, error: null }`.\n\n**Errors:** 404 (module disabled), 422 (bad limit)."],
['method' => 'GET', 'uri' => 'api/v1/saving-schemes/{id}',
    'description' => "## Show a saving scheme\n\nOne published+active scheme with its category. No auth. Module-gated: `saving_schemes`.\n\n**Path:** `id` (numeric).\n\n**Response:** `{ data: SavingScheme, meta: {}, error: null }`.\n\n**Errors:** 404 (not found / not public)."],
['method' => 'GET', 'uri' => 'api/v1/saving-scheme-categories',
    'description' => "## List scheme categories\n\nActive categories for filter UI. No auth. Module-gated: `saving_schemes`.\n\n**Response:** `{ data: { items: [{ id, name_en, name_ne, description_en, description_ne }] }, meta: {}, error: null }`."],
```

Then run:
```bash
php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```
Expected: completes without error; the three URIs are present.

- [ ] **Step 9: Verify the API routes register.**

Run: `php artisan route:list --path=api/v1/saving --columns=Method,URI,Middleware`
Expected: 3 routes with `module:saving_schemes` middleware, no auth middleware.

- [ ] **Step 10: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Http/Resources/SavingSchemeResource.php app/Http/Resources/SavingSchemeCategoryResource.php app/Http/Controllers/Api/V1/SavingSchemes/ routes/tenant-api.php database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Modules/SavingSchemes/ApiSavingSchemeTest.php
git commit -m "feat(saving-schemes): public REST API + resources + API-tester sync + tests"
```

---

### Task 10: Public website page (TDD, controller-level)

**Files:**
- Create: `app/Http/Controllers/Web/SavingSchemesPublicController.php`
- Create: `resources/views/public/saving-schemes/index.blade.php`
- Create: `resources/views/public/saving-schemes/show.blade.php`
- Modify: `routes/tenant-web.php`
- Test: `tests/Feature/Modules/SavingSchemes/PublicPageTest.php`

> Mirror `app/Http/Controllers/Web/ProfessionalsPublicController.php` + `resources/views/public/professionals/{index,show}.blade.php`. **No Alpine.js** — category filter is plain GET links.

- [ ] **Step 1: Write the failing test** (controller-level to avoid tenant routing 404). Create `tests/Feature/Modules/SavingSchemes/PublicPageTest.php`:

```php
<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Http\Controllers\Web\SavingSchemesPublicController;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_index_view_lists_only_published_active(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $shown = SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'active']);
        $hidden = SavingScheme::factory()->for($cat)->create(['is_published' => true, 'status' => 'draft']);

        $view = (new SavingSchemesPublicController)->index(new Request);
        $schemes = $view->getData()['schemes'];

        $this->assertTrue($schemes->contains('id', $shown->id));
        $this->assertFalse($schemes->contains('id', $hidden->id));
    }

    public function test_show_view_renders_published_scheme(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create(['is_published' => true, 'status' => 'active']);

        $view = (new SavingSchemesPublicController)->show($scheme->id);

        $this->assertSame($scheme->id, $view->getData()['scheme']->id);
    }

    public function test_show_404_for_draft(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory())->create(['is_published' => false]);

        $this->expectException(NotFoundHttpException::class);
        (new SavingSchemesPublicController)->show($scheme->id);
    }

    /** @test categories passed to index view */
    public function test_index_passes_active_categories(): void
    {
        SavingSchemeCategory::factory()->create(['is_active' => true]);
        SavingSchemeCategory::factory()->create(['is_active' => false]);

        $view = (new SavingSchemesPublicController)->index(new Request);

        $this->assertCount(1, $view->getData()['categories']);
    }
}
```

- [ ] **Step 2: Run — expect failure.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/PublicPageTest.php`
Expected: FAIL — controller missing.

- [ ] **Step 3: Create the public controller.** Create `app/Http/Controllers/Web/SavingSchemesPublicController.php`:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SavingSchemesPublicController extends Controller
{
    public function index(Request $request): View
    {
        $query = SavingScheme::query()->publicVisible()->with('category')->ordered();

        $activeCategory = (int) $request->query('category', 0);
        if ($activeCategory > 0) {
            $query->byCategory($activeCategory);
        }

        return view('public.saving-schemes.index', [
            'schemes' => $query->paginate(12)->withQueryString(),
            'categories' => SavingSchemeCategory::query()->active()->get(),
            'activeCategory' => $activeCategory,
        ]);
    }

    public function show(int $id): View
    {
        $scheme = SavingScheme::query()->publicVisible()->with('category')->findOrFail($id);

        return view('public.saving-schemes.show', ['scheme' => $scheme]);
    }
}
```

- [ ] **Step 4: Create the public index blade (card grid, no Alpine).** Create `resources/views/public/saving-schemes/index.blade.php`. Open `resources/views/public/professionals/index.blade.php` to copy the public layout wrapper (`@extends(...)`/`<x-...>` component) used by this project, then build a card grid. Skeleton (adapt the layout wrapper to match professionals):

```blade
@extends('public.layouts.app')  {{-- USE WHATEVER LAYOUT professionals/index.blade.php EXTENDS --}}

@section('content')
<div class="mx-auto max-w-6xl px-4 py-10">
    <h1 class="mb-6 text-2xl font-semibold">{{ __('saving_schemes.public.heading') }}</h1>

    {{-- Category filter: plain GET links, NO Alpine --}}
    <div class="mb-6 flex flex-wrap gap-2">
        <a href="{{ url()->current() }}"
           class="border px-3 py-1 text-sm {{ $activeCategory === 0 ? 'bg-brand-primary text-white' : '' }}">
            {{ __('saving_schemes.public.all') }}
        </a>
        @foreach ($categories as $c)
            <a href="{{ url()->current() }}?category={{ $c->id }}"
               class="border px-3 py-1 text-sm {{ $activeCategory === $c->id ? 'bg-brand-primary text-white' : '' }}">
                {{ app()->getLocale() === 'ne' ? $c->name_ne : $c->name_en }}
            </a>
        @endforeach
    </div>

    @if ($schemes->isEmpty())
        <p class="text-gray-500">{{ __('saving_schemes.public.empty') }}</p>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($schemes as $scheme)
                <a href="{{ route('public.saving-schemes.show', $scheme) }}"
                   class="block border p-4 transition hover:shadow">
                    <div class="mb-1 text-xs text-gray-500">
                        {{ app()->getLocale() === 'ne' ? $scheme->category?->name_ne : $scheme->category?->name_en }}
                    </div>
                    <div class="text-lg font-medium">
                        {{ app()->getLocale() === 'ne' ? $scheme->name_ne : $scheme->name_en }}
                    </div>
                    <div class="mt-2 text-sm">
                        {{ __('saving_schemes.public.interest_rate') }}: <strong>{{ $scheme->interest_rate }}%</strong>
                    </div>
                    @if ($scheme->deposit_terms_en || $scheme->deposit_terms_ne)
                        <div class="mt-1 text-sm text-gray-600">
                            {{ __('saving_schemes.public.deposit_duration') }}:
                            {{ app()->getLocale() === 'ne' ? $scheme->deposit_terms_ne : $scheme->deposit_terms_en }}
                        </div>
                    @endif
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $schemes->links() }}</div>
    @endif
</div>
@endsection
```

- [ ] **Step 5: Create the public show blade.** Create `resources/views/public/saving-schemes/show.blade.php` (same layout wrapper; render category, name, interest rate, deposit duration, description — locale-aware with the other language as fallback). Skeleton body:

```blade
@extends('public.layouts.app')

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10">
    <a href="{{ route('public.saving-schemes.index') }}" class="text-sm text-brand-primary">&larr; {{ __('saving_schemes.public.heading') }}</a>
    <div class="mt-2 text-xs text-gray-500">{{ app()->getLocale() === 'ne' ? $scheme->category?->name_ne : $scheme->category?->name_en }}</div>
    <h1 class="text-2xl font-semibold">{{ app()->getLocale() === 'ne' ? $scheme->name_ne : $scheme->name_en }}</h1>

    <dl class="mt-4 space-y-2 text-sm">
        <div><dt class="inline text-gray-500">{{ __('saving_schemes.public.interest_rate') }}:</dt> <dd class="inline font-medium">{{ $scheme->interest_rate }}%</dd></div>
        @if ($scheme->deposit_terms_en || $scheme->deposit_terms_ne)
            <div><dt class="inline text-gray-500">{{ __('saving_schemes.public.deposit_duration') }}:</dt>
            <dd class="inline">{{ app()->getLocale() === 'ne' ? $scheme->deposit_terms_ne : $scheme->deposit_terms_en }}</dd></div>
        @endif
    </dl>

    @if ($scheme->description_en || $scheme->description_ne)
        <div class="prose mt-6 whitespace-pre-line">{{ app()->getLocale() === 'ne' ? $scheme->description_ne : $scheme->description_en }}</div>
    @endif
</div>
@endsection
```

- [ ] **Step 6: Register the public routes.** In `routes/tenant-web.php`, near the public professionals block (~line 239), add:

```php
Route::middleware('module:saving_schemes')->group(function (): void {
    Route::get('/saving-schemes', [\App\Http\Controllers\Web\SavingSchemesPublicController::class, 'index'])->name('public.saving-schemes.index');
    Route::get('/saving-schemes/{id}', [\App\Http\Controllers\Web\SavingSchemesPublicController::class, 'show'])->whereNumber('id')->name('public.saving-schemes.show');
});
```

> The `route('public.saving-schemes.show', $scheme)` in the blade passes the model; ensure the param name `{id}` resolves — since it's `whereNumber('id')` and not route-model-bound, pass `$scheme->id` explicitly in the blade if needed: `route('public.saving-schemes.show', $scheme->id)`.

- [ ] **Step 7: Run the public test — expect PASS.**

Run: `php artisan test tests/Feature/Modules/SavingSchemes/PublicPageTest.php`
Expected: PASS (4 tests).

- [ ] **Step 8: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add app/Http/Controllers/Web/SavingSchemesPublicController.php resources/views/public/saving-schemes/ routes/tenant-web.php tests/Feature/Modules/SavingSchemes/PublicPageTest.php
git commit -m "feat(saving-schemes): public card-grid page + detail (no Alpine) + tests"
```

---

### Task 11: Starter category seeder + app-integration doc

**Files:**
- Create: `database/seeders/SavingSchemeCategorySeeder.php`
- Create: `docs/30-modules/saving-schemes/api-integration.md`

- [ ] **Step 1: Create the seeder.** Create `database/seeders/SavingSchemeCategorySeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\SavingSchemeCategory;
use Illuminate\Database\Seeder;

class SavingSchemeCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name_en' => 'Regular Saving', 'name_ne' => 'नियमित बचत', 'position' => 10],
            ['name_en' => 'Compulsory Saving', 'name_ne' => 'अनिवार्य बचत', 'position' => 20],
            ['name_en' => 'Fixed Deposit', 'name_ne' => 'मुद्दती बचत', 'position' => 30],
            ['name_en' => 'Child Saving', 'name_ne' => 'बाल बचत', 'position' => 40],
        ];

        foreach ($categories as $c) {
            SavingSchemeCategory::query()->firstOrCreate(
                ['name_en' => $c['name_en']],
                ['name_ne' => $c['name_ne'], 'position' => $c['position'], 'is_active' => true],
            );
        }
    }
}
```

> This seeder is per-tenant. It is NOT auto-run; tenant admins create their own categories. It exists for demo/dev. Do not add it to a global `DatabaseSeeder` that runs centrally. If the project has a tenant seeder registry, the implementer may register it there; otherwise leave it standalone.

- [ ] **Step 2: Create the integration doc.** Create `docs/30-modules/saving-schemes/api-integration.md`:

````markdown
# Saving Schemes — App Integration Guide

Public, read-only API for the **Saving Schemes** (बचत किसिम) module. Use it to show a cooperative's savings-scheme catalogue in the mobile app.

## Base & gating

- Base URL: `https://<tenant>.fewaoms.com/api/v1`
- **No authentication** — all endpoints are public.
- **Module-gated:** if the tenant has not enabled the `saving_schemes` module, every endpoint returns **404**. Treat 404 on the list endpoint as "module not available for this organization" and hide the feature.
- Bilingual: every text field has `_en` and `_ne` variants; both are always returned. Optional `?lang=en|ne` is accepted for parity but does not change which fields are present — render the variant you need.

## Envelope

Every response uses:

```json
{ "data": ..., "meta": { ... }, "error": null }
```

On error, `data` is `null` and `error` is `{ "code": "...", "message": "...", "details": [] }`.

## Endpoints

### GET /api/v1/saving-schemes

List published, active schemes (cursor-paginated).

Query params:
- `category` (int, optional) — filter by category id.
- `q` (string, optional) — case-insensitive match on `name_en`/`name_ne`.
- `limit` (int, optional, 1–50, default 20) — page size.

Response:

```json
{
  "data": {
    "items": [
      {
        "id": 12,
        "name_en": "Daily Saving",
        "name_ne": "दैनिक बचत",
        "category": { "id": 3, "name_en": "Regular Saving", "name_ne": "नियमित बचत" },
        "interest_rate": 8.5,
        "deposit_terms_en": "5 years",
        "deposit_terms_ne": "५ वर्ष",
        "description_en": "…",
        "description_ne": "…",
        "status": "active"
      }
    ]
  },
  "meta": { "next_cursor": "eyJpZCI6MTJ9", "prev_cursor": null },
  "error": null
}
```

Pagination: pass `meta.next_cursor` back as `?cursor=<value>` to fetch the next page. A `null` `next_cursor` means the last page.

### GET /api/v1/saving-schemes/{id}

One scheme (published + active only).

```json
{ "data": { "id": 12, "name_en": "…", "category": { … }, "interest_rate": 8.5, "deposit_terms_en": "…", "deposit_terms_ne": "…", "description_en": "…", "description_ne": "…", "status": "active" }, "meta": {}, "error": null }
```

Returns **404** if the scheme is missing, draft, unpublished, or closed.

### GET /api/v1/saving-scheme-categories

Active categories — use for the filter chips.

```json
{ "data": { "items": [ { "id": 3, "name_en": "Regular Saving", "name_ne": "नियमित बचत", "description_en": null, "description_ne": null } ] }, "meta": {}, "error": null }
```

## Field dictionary

| Field | Type | Notes |
|---|---|---|
| `id` | int | scheme id |
| `name_en` / `name_ne` | string | scheme name |
| `category` | object \| absent | `{ id, name_en, name_ne }` (present on list + show) |
| `interest_rate` | number | annual %, e.g. `8.5` |
| `deposit_terms_en` / `deposit_terms_ne` | string \| null | free-text deposit/maturity duration (पुगिकरण अवधि) |
| `description_en` / `description_ne` | string \| null | free text; render with line breaks preserved |
| `status` | string | always `active` on public endpoints |

## Errors

| HTTP | Meaning |
|---|---|
| 404 | Module disabled for tenant, or scheme not found / not public |
| 422 | Invalid `limit` (outside 1–50) |
````

- [ ] **Step 3: Commit.**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add database/seeders/SavingSchemeCategorySeeder.php docs/30-modules/saving-schemes/api-integration.md
git commit -m "docs(saving-schemes): starter category seeder + Flutter API integration guide"
```

---

### Task 12: Full-suite verification + module sync

- [ ] **Step 1: Run the whole module test suite.**

Run: `php artisan test --filter=SavingScheme`
Expected: ALL pass — 2 unit (scope) + 2 unit (publish) ... actually count: SavingSchemeScopeTest(3) + SavingSchemePublishStateTest(2) + AdminPageTest(4) + AdminSchemeCrudTest(5) + AdminCategoryCrudTest(3) + ApiSavingSchemeTest(5) + PublicPageTest(4) = **26 assertions across ~7 test classes**. 0 failures.

- [ ] **Step 2: Run Pint on the new files.**

Run: `vendor/bin/pint app/Models/SavingScheme.php app/Models/SavingSchemeCategory.php app/Http/Controllers/Api/V1/SavingSchemes app/Http/Controllers/Web/SavingSchemesPublicController.php app/Http/Resources/SavingSchemeResource.php app/Http/Resources/SavingSchemeCategoryResource.php app/Livewire/Admin/SavingSchemes`
Expected: no style errors (or auto-fixed). Commit any fixes.

- [ ] **Step 3: Confirm module visibility for the cooperative sector** (no broken manifest).

Run: `php artisan tinker --execute="echo App\Support\Modules\ModuleRegistry::class;"` then verify the module resolves for the sector (adapt to the real ModuleRegistry API — e.g. `ModuleRegistry::forSector('cooperative')` should include `saving_schemes`). If the project has the `modules:reseed-existing` command, note it for the deploy step:

```bash
php artisan route:list --name=saving-schemes >/dev/null && echo "routes ok"
```

- [ ] **Step 4: Final commit (Pint fixes, if any).**

```bash
[ "$(git branch --show-current)" = "worktree-feature+saving-schemes" ] || { echo "ABORT"; exit 1; }
git add -p   # review; stage only saving-schemes files
git commit -m "style(saving-schemes): pint formatting"
```

---

## Deploy notes (for the merge/deploy gate — orchestrator runs these, NOT part of the in-worktree build)

1. After merge to `main` and deploy, run the module sync so existing `cooperative` tenants see the module in the App Store:
   ```bash
   php artisan modules:reseed-existing --sector=cooperative
   ```
   (Additive only — never uninstalls. Use `--dry-run` first.)
2. The deploy pipeline already runs `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder` — confirm the 3 new endpoints appear in the superadmin API tester.
3. Enable the module on a test cooperative tenant (superadmin App Store), create a category + scheme, and verify: admin tabs work, public `/saving-schemes` card grid renders, `/api/v1/saving-schemes` returns the scheme.

---

## Self-Review

**Spec coverage:**
- Two tenant tables → Task 2. ✓
- Models + scopes (publicVisible/search/ordered) → Task 3. ✓
- Admin tabbed CRUD (schemes + categories) → Tasks 5–7. ✓
- Module manifest + cooperative sector + permissions → Task 1. ✓
- Sidebar menu item → Task 8. ✓
- Public no-auth API (list/show/categories) + envelope + API-tester sync → Task 9. ✓
- Public card-grid + detail page, no Alpine → Task 10. ✓
- App-integration markdown → Task 11. ✓
- ~12 tests (delivered ~26 assertions across 7 classes; exceeds target) → Tasks 3,5,6,7,9,10. ✓
- Bilingual everywhere (lang files + `_en`/`_ne`) → Task 4 + all fields. ✓

**Placeholder scan:** Blade views use "mirror reference file + skeleton" because the project's public/admin layout wrappers are codebase-specific; the skeletons include all required controls/fields and name the exact reference file to copy the wrapper from. No `TODO`/`TBD`. The `>` NOTE callouts are verification instructions, not gaps.

**Type consistency:** Model scope names (`publicVisible`, `search`, `ordered`, `byCategory`) are identical across Task 3 (definition), Task 9 (API), Task 10 (public). Component property `schemeId`/`categoryId` matches route params in Task 8. Permission strings `saving_schemes.view|create|update|delete` identical across manifest (T1), seeder (T1), components (T5–7), routes (T8). Resource keys match the integration doc (T11).

**Known soft spots the executor must verify against live code (called out inline):** `PermissionHelper::adminCan` import path; `@can` admin-gate resolution vs `PermissionHelper`; the public layout wrapper name; the `config('modules...')` access path; the icon component name. Each has a NOTE with the fallback.
