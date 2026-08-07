# Training Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a tenant-scoped Training module: admin manages programs and categories on web; mobile-app users enroll one-click, mark complete one-click, and receive an auto-issued certificate via the existing Certificates module.

**Architecture:** Four new tables in the **tenant** database (`training_categories`, `trainings`, `training_materials`, `training_enrollments`), backed by Eloquent models + factories. Two services centralize policy (`TrainingAccessService`) and the enroll/complete state machine (`TrainingEnrollmentService`). Admin uses Livewire components mirroring the Events/News pattern. Mobile users hit `/api/v1/training/*` endpoints registered in `routes/tenant-api.php` and synced into `ApiEndpointDescriptionsSeeder`. Notifications and certificates reuse existing infrastructure.

**Tech Stack:** Laravel 12 (tenancy via `stancl/tenancy`), Livewire 3, Sanctum API auth, MySQL, PHPUnit, Pint. Test base: `Tests\TestCase` with `Tests\Concerns\RefreshTwoDatabases`. Bilingual fields use `_en` / `_ne` columns.

**Spec:** `docs/superpowers/specs/2026-05-12-training-module-design.md`

---

## File Plan

**New files (32):**

```
web/
├── config/modules.php                                                       # MODIFY (add 'training' entry)
├── database/
│   ├── factories/
│   │   ├── TrainingCategoryFactory.php
│   │   ├── TrainingFactory.php
│   │   ├── TrainingMaterialFactory.php
│   │   └── TrainingEnrollmentFactory.php
│   ├── migrations/tenant/
│   │   ├── 2026_05_12_120000_create_training_categories_table.php
│   │   ├── 2026_05_12_120001_create_trainings_table.php
│   │   ├── 2026_05_12_120002_create_training_materials_table.php
│   │   └── 2026_05_12_120003_create_training_enrollments_table.php
│   └── seeders/ApiEndpointDescriptionsSeeder.php                            # MODIFY (add 7 endpoints)
├── app/
│   ├── Models/
│   │   ├── TrainingCategory.php
│   │   ├── Training.php
│   │   ├── TrainingMaterial.php
│   │   └── TrainingEnrollment.php
│   ├── Services/Training/
│   │   ├── TrainingAccessService.php
│   │   └── TrainingEnrollmentService.php
│   ├── Notifications/
│   │   ├── TrainingEnrolled.php
│   │   └── TrainingCompleted.php
│   ├── Livewire/Admin/Training/
│   │   ├── CategoryTable.php
│   │   ├── CategoryForm.php
│   │   ├── TrainingTable.php
│   │   ├── TrainingForm.php
│   │   └── EnrollmentTable.php
│   ├── Http/Controllers/Api/V1/Training/
│   │   ├── TrainingCategoryController.php
│   │   ├── TrainingController.php
│   │   └── TrainingEnrollmentController.php
├── resources/views/livewire/admin/training/
│   ├── category-table.blade.php
│   ├── category-form.blade.php
│   ├── training-table.blade.php
│   ├── training-form.blade.php
│   └── enrollment-table.blade.php
├── routes/tenant-web.php                                                    # MODIFY (admin routes)
└── routes/tenant-api.php                                                    # MODIFY (api routes)
```

**Test files (12):**

```
tests/Feature/
├── Models/
│   ├── TrainingCategoryTest.php
│   ├── TrainingTest.php
│   ├── TrainingMaterialTest.php
│   └── TrainingEnrollmentTest.php
├── Services/Training/
│   ├── TrainingAccessServiceTest.php
│   └── TrainingEnrollmentServiceTest.php
├── Livewire/Admin/Training/
│   ├── CategoryTableTest.php
│   ├── TrainingFormTest.php
│   └── EnrollmentTableTest.php
├── Api/V1/Training/
│   ├── TrainingApiTest.php
│   └── TrainingEnrollmentApiTest.php
└── Database/Seeders/
    └── TrainingApiEndpointsSeededTest.php
```

---

## Task 1: Create feature branch

**Files:** none

- [ ] **Step 1: Cut the branch**

```bash
cd web
git checkout main
git pull --ff-only origin main
git checkout -b feature/training-module
```

- [ ] **Step 2: Verify clean working tree**

Run: `git status`
Expected: `On branch feature/training-module — nothing to commit, working tree clean`

---

## Task 2: Add module registry entry

**Files:**
- Modify: `web/config/modules.php`

- [ ] **Step 1: Write registry presence test**

Create `tests/Feature/Modules/TrainingModuleRegistryTest.php`:

```php
<?php

namespace Tests\Feature\Modules;

use Tests\TestCase;

class TrainingModuleRegistryTest extends TestCase
{
    public function test_training_module_is_registered(): void
    {
        $modules = config('modules');
        $this->assertArrayHasKey('training', $modules);

        $training = $modules['training'];
        $this->assertSame('Training', $training['name']);
        $this->assertSame('Documents', $training['category']);
        $this->assertSame(['*'], $training['default_sectors']);
        $this->assertFalse($training['default_install']);
        $this->assertSame('documents', $training['plan_capability']);
        $this->assertContains('certificates', $training['requires']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Modules/TrainingModuleRegistryTest.php`
Expected: FAIL — `Failed asserting that an array has the key 'training'`

- [ ] **Step 3: Add module entry to `config/modules.php`**

In `config/modules.php`, add this entry to the returned array (alphabetical placement after `terms_page` or near other Documents-category modules):

```php
'training' => [
    'name' => 'Training',
    'description' => 'Training programs with enrollment, materials, and completion certificates.',
    'icon' => 'academic-cap',
    'color' => 'indigo',
    'category' => 'Documents',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => 'documents',
    'requires' => ['certificates'],
],
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Modules/TrainingModuleRegistryTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add config/modules.php tests/Feature/Modules/TrainingModuleRegistryTest.php
git commit -m "feat(training): register training module in modules registry"
```

---

## Task 3: `training_categories` migration

**Files:**
- Create: `web/database/migrations/tenant/2026_05_12_120000_create_training_categories_table.php`
- Test: `tests/Feature/Models/TrainingCategoryTest.php` (schema check only — full model tests later)

- [ ] **Step 1: Write the failing schema test**

Create `tests/Feature/Models/TrainingCategoryTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_categories_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_categories'));

        $expected = [
            'id', 'name_en', 'name_ne', 'slug',
            'description_en', 'description_ne',
            'order_index', 'is_active', 'created_at', 'updated_at',
        ];

        foreach ($expected as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_categories', $column),
                "training_categories.$column missing"
            );
        }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Models/TrainingCategoryTest.php`
Expected: FAIL — `Failed asserting that false is true.` (table does not exist)

- [ ] **Step 3: Write the migration**

Create `database/migrations/tenant/2026_05_12_120000_create_training_categories_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_ne', 150)->nullable();
            $table->string('slug', 160)->unique();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_categories');
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Models/TrainingCategoryTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120000_create_training_categories_table.php tests/Feature/Models/TrainingCategoryTest.php
git commit -m "feat(training): create training_categories table"
```

---

## Task 4: `trainings` migration

**Files:**
- Create: `web/database/migrations/tenant/2026_05_12_120001_create_trainings_table.php`
- Modify: `tests/Feature/Models/TrainingTest.php` (new file)

- [ ] **Step 1: Write the failing schema test**

Create `tests/Feature/Models/TrainingTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainings_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('trainings'));

        $expected = [
            'id', 'training_category_id',
            'title_en', 'title_ne', 'slug',
            'summary_en', 'summary_ne',
            'description_en', 'description_ne',
            'cover_image_path',
            'access_tier', 'certificate_template_id',
            'is_published', 'published_at',
            'order_index', 'deleted_at',
            'created_at', 'updated_at',
        ];

        foreach ($expected as $column) {
            $this->assertTrue(
                Schema::hasColumn('trainings', $column),
                "trainings.$column missing"
            );
        }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Models/TrainingTest.php`
Expected: FAIL — table does not exist

- [ ] **Step 3: Write the migration**

Create `database/migrations/tenant/2026_05_12_120001_create_trainings_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_category_id')
                ->constrained('training_categories')
                ->restrictOnDelete();

            $table->string('title_en', 200);
            $table->string('title_ne', 200)->nullable();
            $table->string('slug', 220)->unique();

            $table->string('summary_en', 500)->nullable();
            $table->string('summary_ne', 500)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();

            $table->string('cover_image_path')->nullable();

            // public | registered | member
            $table->enum('access_tier', ['public', 'registered', 'member'])
                ->default('member');

            $table->foreignId('certificate_template_id')
                ->nullable()
                ->constrained('certificate_templates')
                ->nullOnDelete();

            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();

            $table->unsignedInteger('order_index')->default(0);

            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_published', 'published_at']);
            $table->index(['access_tier', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trainings');
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Models/TrainingTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120001_create_trainings_table.php tests/Feature/Models/TrainingTest.php
git commit -m "feat(training): create trainings table"
```

---

## Task 5: `training_materials` migration

**Files:**
- Create: `web/database/migrations/tenant/2026_05_12_120002_create_training_materials_table.php`
- Test: `tests/Feature/Models/TrainingMaterialTest.php` (new file)

- [ ] **Step 1: Write the failing schema test**

Create `tests/Feature/Models/TrainingMaterialTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingMaterialTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_materials_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_materials'));

        foreach ([
            'id', 'training_id', 'type',
            'label_en', 'label_ne', 'file_path', 'url',
            'order_index', 'created_at', 'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_materials', $column),
                "training_materials.$column missing"
            );
        }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Models/TrainingMaterialTest.php`
Expected: FAIL — table missing

- [ ] **Step 3: Write the migration**

Create `database/migrations/tenant/2026_05_12_120002_create_training_materials_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')
                ->constrained('trainings')
                ->cascadeOnDelete();

            $table->enum('type', ['file', 'link']);
            $table->string('label_en', 200);
            $table->string('label_ne', 200)->nullable();

            $table->string('file_path')->nullable();
            $table->string('url', 2048)->nullable();

            $table->unsignedInteger('order_index')->default(0);
            $table->timestamps();

            $table->index(['training_id', 'order_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_materials');
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Models/TrainingMaterialTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120002_create_training_materials_table.php tests/Feature/Models/TrainingMaterialTest.php
git commit -m "feat(training): create training_materials table"
```

---

## Task 6: `training_enrollments` migration

**Files:**
- Create: `web/database/migrations/tenant/2026_05_12_120003_create_training_enrollments_table.php`
- Test: `tests/Feature/Models/TrainingEnrollmentTest.php` (new file)

- [ ] **Step 1: Write the failing schema test**

Create `tests/Feature/Models/TrainingEnrollmentTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_enrollments_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('training_enrollments'));

        foreach ([
            'id', 'training_id', 'user_id', 'member_id',
            'enrolled_at', 'completed_at', 'certificate_issue_id',
            'created_at', 'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('training_enrollments', $column),
                "training_enrollments.$column missing"
            );
        }
    }

    public function test_training_id_and_user_id_are_unique_together(): void
    {
        $indexes = collect(DB::select("SHOW INDEX FROM training_enrollments"))
            ->where('Non_unique', 0)
            ->groupBy('Key_name')
            ->map(fn ($rows) => $rows->pluck('Column_name')->all())
            ->values()
            ->all();

        $this->assertContains(['training_id', 'user_id'], $indexes);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Models/TrainingEnrollmentTest.php`
Expected: FAIL — table missing

- [ ] **Step 3: Write the migration**

Create `database/migrations/tenant/2026_05_12_120003_create_training_enrollments_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')
                ->constrained('trainings')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('member_id')
                ->nullable()
                ->constrained('members')
                ->nullOnDelete();

            $table->timestamp('enrolled_at');
            $table->timestamp('completed_at')->nullable();

            $table->foreignId('certificate_issue_id')
                ->nullable()
                ->constrained('certificate_issues')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['training_id', 'user_id']);
            $table->index(['user_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_enrollments');
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Models/TrainingEnrollmentTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/tenant/2026_05_12_120003_create_training_enrollments_table.php tests/Feature/Models/TrainingEnrollmentTest.php
git commit -m "feat(training): create training_enrollments table"
```

---

## Task 7: `TrainingCategory` model + factory

**Files:**
- Create: `web/app/Models/TrainingCategory.php`
- Create: `web/database/factories/TrainingCategoryFactory.php`
- Modify: `tests/Feature/Models/TrainingCategoryTest.php` (add model tests)

- [ ] **Step 1: Add model-behavior tests to the existing test file**

Append to `tests/Feature/Models/TrainingCategoryTest.php`:

```php
    public function test_factory_creates_a_persisted_category(): void
    {
        $category = \App\Models\TrainingCategory::factory()->create();

        $this->assertNotNull($category->id);
        $this->assertNotEmpty($category->name_en);
        $this->assertNotEmpty($category->slug);
        $this->assertTrue($category->is_active);
    }

    public function test_resolves_localized_name(): void
    {
        $category = \App\Models\TrainingCategory::factory()->create([
            'name_en' => 'Board Training',
            'name_ne' => 'बोर्ड तालिम',
        ]);

        $this->assertSame('Board Training', $category->localizedName('en'));
        $this->assertSame('बोर्ड तालिम', $category->localizedName('ne'));
        $this->assertSame('Board Training', $category->localizedName('xx'));
    }
```

- [ ] **Step 2: Run to verify failures**

Run: `php artisan test tests/Feature/Models/TrainingCategoryTest.php`
Expected: FAIL — `Class "App\Models\TrainingCategory" not found`

- [ ] **Step 3: Create the model**

Create `app/Models/TrainingCategory.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name_en',
        'name_ne',
        'slug',
        'description_en',
        'description_ne',
        'order_index',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order_index' => 'integer',
    ];

    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class);
    }

    public function localizedName(string $locale): string
    {
        return $locale === 'ne' && $this->name_ne
            ? $this->name_ne
            : $this->name_en;
    }

    public function localizedDescription(string $locale): ?string
    {
        return $locale === 'ne' && $this->description_ne
            ? $this->description_ne
            : $this->description_en;
    }
}
```

- [ ] **Step 4: Create the factory**

Create `database/factories/TrainingCategoryFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\TrainingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TrainingCategoryFactory extends Factory
{
    protected $model = TrainingCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name_en' => ucwords($name),
            'name_ne' => null,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->randomNumber(4),
            'description_en' => $this->faker->sentence(),
            'description_ne' => null,
            'order_index' => 0,
            'is_active' => true,
        ];
    }
}
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/Models/TrainingCategoryTest.php`
Expected: PASS (all 3 tests green)

- [ ] **Step 6: Commit**

```bash
git add app/Models/TrainingCategory.php database/factories/TrainingCategoryFactory.php tests/Feature/Models/TrainingCategoryTest.php
git commit -m "feat(training): add TrainingCategory model + factory"
```

---

## Task 8: `Training` model + factory

**Files:**
- Create: `web/app/Models/Training.php`
- Create: `web/database/factories/TrainingFactory.php`
- Modify: `tests/Feature/Models/TrainingTest.php`

- [ ] **Step 1: Append model tests**

Append to `tests/Feature/Models/TrainingTest.php`:

```php
    public function test_factory_creates_a_published_training_with_category(): void
    {
        $training = \App\Models\Training::factory()->create();

        $this->assertNotNull($training->id);
        $this->assertNotNull($training->training_category_id);
        $this->assertContains($training->access_tier, ['public', 'registered', 'member']);
    }

    public function test_relations_resolve(): void
    {
        $training = \App\Models\Training::factory()->create();
        $this->assertInstanceOf(\App\Models\TrainingCategory::class, $training->category);
    }

    public function test_localized_title_and_summary(): void
    {
        $training = \App\Models\Training::factory()->create([
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'summary_en' => 'Intro',
            'summary_ne' => null,
        ]);

        $this->assertSame('Hello', $training->localizedTitle('en'));
        $this->assertSame('नमस्ते', $training->localizedTitle('ne'));
        $this->assertSame('Intro', $training->localizedSummary('ne')); // falls back
    }
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Models/TrainingTest.php`
Expected: FAIL — model missing

- [ ] **Step 3: Create model**

Create `app/Models/Training.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Training extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TIER_PUBLIC = 'public';
    public const TIER_REGISTERED = 'registered';
    public const TIER_MEMBER = 'member';

    protected $fillable = [
        'training_category_id',
        'title_en',
        'title_ne',
        'slug',
        'summary_en',
        'summary_ne',
        'description_en',
        'description_ne',
        'cover_image_path',
        'access_tier',
        'certificate_template_id',
        'is_published',
        'published_at',
        'order_index',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'order_index' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(TrainingCategory::class, 'training_category_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class)->orderBy('order_index');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class);
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    public function localizedTitle(string $locale): string
    {
        return $locale === 'ne' && $this->title_ne
            ? $this->title_ne
            : $this->title_en;
    }

    public function localizedSummary(string $locale): ?string
    {
        return $locale === 'ne' && $this->summary_ne
            ? $this->summary_ne
            : $this->summary_en;
    }

    public function localizedDescription(string $locale): ?string
    {
        return $locale === 'ne' && $this->description_ne
            ? $this->description_ne
            : $this->description_en;
    }
}
```

- [ ] **Step 4: Create factory**

Create `database/factories/TrainingFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TrainingFactory extends Factory
{
    protected $model = Training::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->sentence(4);

        return [
            'training_category_id' => TrainingCategory::factory(),
            'title_en' => rtrim($title, '.'),
            'title_ne' => null,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->randomNumber(4),
            'summary_en' => $this->faker->sentence(),
            'summary_ne' => null,
            'description_en' => $this->faker->paragraph(),
            'description_ne' => null,
            'cover_image_path' => null,
            'access_tier' => Training::TIER_MEMBER,
            'certificate_template_id' => null,
            'is_published' => true,
            'published_at' => now()->subDay(),
            'order_index' => 0,
        ];
    }

    public function unpublished(): self
    {
        return $this->state(fn () => [
            'is_published' => false,
            'published_at' => null,
        ]);
    }

    public function public(): self
    {
        return $this->state(fn () => ['access_tier' => Training::TIER_PUBLIC]);
    }

    public function registered(): self
    {
        return $this->state(fn () => ['access_tier' => Training::TIER_REGISTERED]);
    }
}
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Models/TrainingTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Models/Training.php database/factories/TrainingFactory.php tests/Feature/Models/TrainingTest.php
git commit -m "feat(training): add Training model + factory"
```

---

## Task 9: `TrainingMaterial` model + factory

**Files:**
- Create: `web/app/Models/TrainingMaterial.php`
- Create: `web/database/factories/TrainingMaterialFactory.php`
- Modify: `tests/Feature/Models/TrainingMaterialTest.php`

- [ ] **Step 1: Append model tests**

```php
    public function test_factory_creates_a_link_material_by_default(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->create();

        $this->assertNotNull($material->training_id);
        $this->assertContains($material->type, ['file', 'link']);
    }

    public function test_file_state_sets_file_path_and_clears_url(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->file()->create();
        $this->assertSame('file', $material->type);
        $this->assertNotNull($material->file_path);
        $this->assertNull($material->url);
    }

    public function test_link_state_sets_url_and_clears_file_path(): void
    {
        $material = \App\Models\TrainingMaterial::factory()->link()->create();
        $this->assertSame('link', $material->type);
        $this->assertNotNull($material->url);
        $this->assertNull($material->file_path);
    }
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Models/TrainingMaterialTest.php`
Expected: FAIL — model missing

- [ ] **Step 3: Create model**

Create `app/Models/TrainingMaterial.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingMaterial extends Model
{
    use HasFactory;

    public const TYPE_FILE = 'file';
    public const TYPE_LINK = 'link';

    protected $fillable = [
        'training_id',
        'type',
        'label_en',
        'label_ne',
        'file_path',
        'url',
        'order_index',
    ];

    protected $casts = [
        'order_index' => 'integer',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function localizedLabel(string $locale): string
    {
        return $locale === 'ne' && $this->label_ne
            ? $this->label_ne
            : $this->label_en;
    }

    protected static function booted(): void
    {
        static::saving(function (TrainingMaterial $material): void {
            if ($material->type === self::TYPE_FILE) {
                $material->url = null;
            } elseif ($material->type === self::TYPE_LINK) {
                $material->file_path = null;
            }
        });
    }
}
```

- [ ] **Step 4: Create factory**

Create `database/factories/TrainingMaterialFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrainingMaterialFactory extends Factory
{
    protected $model = TrainingMaterial::class;

    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'type' => TrainingMaterial::TYPE_LINK,
            'label_en' => $this->faker->sentence(3),
            'label_ne' => null,
            'file_path' => null,
            'url' => $this->faker->url(),
            'order_index' => 0,
        ];
    }

    public function file(): self
    {
        return $this->state(fn () => [
            'type' => TrainingMaterial::TYPE_FILE,
            'file_path' => 'tenant/training/'.$this->faker->uuid().'.pdf',
            'url' => null,
        ]);
    }

    public function link(): self
    {
        return $this->state(fn () => [
            'type' => TrainingMaterial::TYPE_LINK,
            'file_path' => null,
            'url' => $this->faker->url(),
        ]);
    }
}
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Models/TrainingMaterialTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Models/TrainingMaterial.php database/factories/TrainingMaterialFactory.php tests/Feature/Models/TrainingMaterialTest.php
git commit -m "feat(training): add TrainingMaterial model + factory"
```

---

## Task 10: `TrainingEnrollment` model + factory

**Files:**
- Create: `web/app/Models/TrainingEnrollment.php`
- Create: `web/database/factories/TrainingEnrollmentFactory.php`
- Modify: `tests/Feature/Models/TrainingEnrollmentTest.php`

- [ ] **Step 1: Append model tests**

```php
    public function test_factory_creates_an_enrollment(): void
    {
        $enrollment = \App\Models\TrainingEnrollment::factory()->create();

        $this->assertNotNull($enrollment->training_id);
        $this->assertNotNull($enrollment->user_id);
        $this->assertNotNull($enrollment->enrolled_at);
        $this->assertNull($enrollment->completed_at);
    }

    public function test_completed_state_sets_completed_at(): void
    {
        $enrollment = \App\Models\TrainingEnrollment::factory()->completed()->create();
        $this->assertNotNull($enrollment->completed_at);
    }
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Models/TrainingEnrollmentTest.php`
Expected: FAIL — model missing

- [ ] **Step 3: Create model**

Create `app/Models/TrainingEnrollment.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingEnrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'training_id',
        'user_id',
        'member_id',
        'enrolled_at',
        'completed_at',
        'certificate_issue_id',
    ];

    protected $casts = [
        'enrolled_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function certificateIssue(): BelongsTo
    {
        return $this->belongsTo(CertificateIssue::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
```

- [ ] **Step 4: Create factory**

Create `database/factories/TrainingEnrollmentFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrainingEnrollmentFactory extends Factory
{
    protected $model = TrainingEnrollment::class;

    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'user_id' => User::factory(),
            'member_id' => null,
            'enrolled_at' => now(),
            'completed_at' => null,
            'certificate_issue_id' => null,
        ];
    }

    public function completed(): self
    {
        return $this->state(fn () => ['completed_at' => now()]);
    }
}
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Models/TrainingEnrollmentTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Models/TrainingEnrollment.php database/factories/TrainingEnrollmentFactory.php tests/Feature/Models/TrainingEnrollmentTest.php
git commit -m "feat(training): add TrainingEnrollment model + factory"
```

---

## Task 11: `TrainingAccessService`

**Files:**
- Create: `web/app/Services/Training/TrainingAccessService.php`
- Test: `tests/Feature/Services/Training/TrainingAccessServiceTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Services/Training/TrainingAccessServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Training;

use App\Models\Member;
use App\Models\Training;
use App\Models\User;
use App\Services\Training\TrainingAccessService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingAccessServiceTest extends TestCase
{
    use RefreshDatabase;

    private TrainingAccessService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TrainingAccessService::class);
    }

    public function test_unpublished_training_is_never_visible(): void
    {
        $training = Training::factory()->unpublished()->public()->create();

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertFalse($this->service->canView(User::factory()->create(), $training));
    }

    public function test_public_tier_visible_to_anyone(): void
    {
        $training = Training::factory()->public()->create();

        $this->assertTrue($this->service->canView(null, $training));
        $this->assertTrue($this->service->canView(User::factory()->create(), $training));
    }

    public function test_registered_tier_blocks_anonymous_allows_logged_in(): void
    {
        $training = Training::factory()->registered()->create();

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertTrue($this->service->canView(User::factory()->create(), $training));
    }

    public function test_member_tier_requires_member_record(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $nonMember = User::factory()->create();
        $member = User::factory()->create();
        Member::factory()->create(['user_id' => $member->id]);

        $this->assertFalse($this->service->canView(null, $training));
        $this->assertFalse($this->service->canView($nonMember, $training));
        $this->assertTrue($this->service->canView($member->fresh(), $training));
    }

    public function test_can_enroll_requires_login_for_all_tiers(): void
    {
        $public = Training::factory()->public()->create();
        $registered = Training::factory()->registered()->create();
        $member = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $this->assertFalse($this->service->canEnroll(null, $public));
        $this->assertFalse($this->service->canEnroll(null, $registered));
        $this->assertFalse($this->service->canEnroll(null, $member));
    }

    public function test_can_enroll_member_tier_requires_member_record(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        $nonMember = User::factory()->create();
        $memberUser = User::factory()->create();
        Member::factory()->create(['user_id' => $memberUser->id]);

        $this->assertFalse($this->service->canEnroll($nonMember, $training));
        $this->assertTrue($this->service->canEnroll($memberUser->fresh(), $training));
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Services/Training/TrainingAccessServiceTest.php`
Expected: FAIL — `Class "App\Services\Training\TrainingAccessService" not found`

- [ ] **Step 3: Write the service**

Create `app/Services/Training/TrainingAccessService.php`:

```php
<?php

namespace App\Services\Training;

use App\Models\Training;
use App\Models\User;

class TrainingAccessService
{
    public function canView(?User $user, Training $training): bool
    {
        if (! $training->is_published) {
            return false;
        }

        return match ($training->access_tier) {
            Training::TIER_PUBLIC => true,
            Training::TIER_REGISTERED => $user !== null,
            Training::TIER_MEMBER => $this->userIsMember($user),
            default => false,
        };
    }

    public function canEnroll(?User $user, Training $training): bool
    {
        if ($user === null || ! $training->is_published) {
            return false;
        }

        return match ($training->access_tier) {
            Training::TIER_PUBLIC, Training::TIER_REGISTERED => true,
            Training::TIER_MEMBER => $this->userIsMember($user),
            default => false,
        };
    }

    private function userIsMember(?User $user): bool
    {
        return $user !== null && $user->member()->exists();
    }
}
```

If `User` doesn't already have a `member()` relation, add it in this task. Verify:

```bash
grep -nE "public function member" app/Models/User.php
```

If absent, append to `User.php`:

```php
public function member(): \Illuminate\Database\Eloquent\Relations\HasOne
{
    return $this->hasOne(\App\Models\Member::class);
}
```

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/Services/Training/TrainingAccessServiceTest.php`
Expected: PASS (6 tests green)

- [ ] **Step 5: Commit**

```bash
git add app/Services/Training/TrainingAccessService.php tests/Feature/Services/Training/TrainingAccessServiceTest.php app/Models/User.php
git commit -m "feat(training): add TrainingAccessService for three-tier policy"
```

---

## Task 12: `TrainingEnrollmentService`

**Files:**
- Create: `web/app/Services/Training/TrainingEnrollmentService.php`
- Test: `tests/Feature/Services/Training/TrainingEnrollmentServiceTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Services/Training/TrainingEnrollmentServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Training;

use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Notifications\TrainingCompleted;
use App\Notifications\TrainingEnrolled;
use App\Services\Training\TrainingEnrollmentService;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enroll_creates_one_row_and_is_idempotent(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $training = Training::factory()->create();
        $service = app(TrainingEnrollmentService::class);

        $first = $service->enroll($user, $training);
        $second = $service->enroll($user, $training);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, TrainingEnrollment::count());
        Notification::assertSentToTimes($user, TrainingEnrolled::class, 1);
    }

    public function test_enroll_sets_member_id_when_user_is_a_member(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        $training = Training::factory()->create();

        $enrollment = app(TrainingEnrollmentService::class)->enroll($user->fresh(), $training);

        $this->assertSame($member->id, $enrollment->member_id);
    }

    public function test_complete_sets_completed_at_and_issues_certificate(): void
    {
        Notification::fake();

        $template = CertificateTemplate::factory()->create();
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);
        $training = Training::factory()->create(['certificate_template_id' => $template->id]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user->fresh(), $training);
        $completed = $service->complete($enrollment);

        $this->assertNotNull($completed->completed_at);
        $this->assertNotNull($completed->certificate_issue_id);
        Notification::assertSentTo($user, TrainingCompleted::class);
    }

    public function test_complete_without_template_skips_certificate(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $training = Training::factory()->create(['certificate_template_id' => null]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user, $training);
        $completed = $service->complete($enrollment);

        $this->assertNotNull($completed->completed_at);
        $this->assertNull($completed->certificate_issue_id);
        Notification::assertSentTo($user, TrainingCompleted::class);
    }

    public function test_complete_is_idempotent(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $training = Training::factory()->create(['certificate_template_id' => null]);
        $service = app(TrainingEnrollmentService::class);

        $enrollment = $service->enroll($user, $training);
        $firstCompletedAt = $service->complete($enrollment)->completed_at;
        $secondCompletedAt = $service->complete($enrollment->fresh())->completed_at;

        $this->assertEquals($firstCompletedAt->toDateTimeString(), $secondCompletedAt->toDateTimeString());
        Notification::assertSentToTimes($user, TrainingCompleted::class, 1);
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Services/Training/TrainingEnrollmentServiceTest.php`
Expected: FAIL — service missing (notifications also missing — they're added next)

- [ ] **Step 3: Stub the two notifications (full impl in Tasks 13–14)**

Create `app/Notifications/TrainingEnrolled.php`:

```php
<?php

namespace App\Notifications;

use App\Models\TrainingEnrollment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class TrainingEnrolled extends Notification
{
    use Queueable;

    public function __construct(public TrainingEnrollment $enrollment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'training_enrolled',
            'training_id' => $this->enrollment->training_id,
            'enrollment_id' => $this->enrollment->id,
        ];
    }
}
```

Create `app/Notifications/TrainingCompleted.php`:

```php
<?php

namespace App\Notifications;

use App\Models\TrainingEnrollment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TrainingCompleted extends Notification
{
    use Queueable;

    public function __construct(public TrainingEnrollment $enrollment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'training_completed',
            'training_id' => $this->enrollment->training_id,
            'enrollment_id' => $this->enrollment->id,
            'certificate_issue_id' => $this->enrollment->certificate_issue_id,
        ];
    }
}
```

- [ ] **Step 4: Write the service**

Create `app/Services/Training/TrainingEnrollmentService.php`:

```php
<?php

namespace App\Services\Training;

use App\Models\AdminUser;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Notifications\TrainingCompleted;
use App\Notifications\TrainingEnrolled;
use App\Services\Certificates\IssueService;
use Illuminate\Support\Facades\DB;

class TrainingEnrollmentService
{
    public function __construct(private IssueService $issueService) {}

    public function enroll(User $user, Training $training): TrainingEnrollment
    {
        return DB::transaction(function () use ($user, $training): TrainingEnrollment {
            $existing = TrainingEnrollment::query()
                ->where('training_id', $training->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                return $existing;
            }

            $enrollment = TrainingEnrollment::query()->create([
                'training_id' => $training->id,
                'user_id' => $user->id,
                'member_id' => $user->member?->id,
                'enrolled_at' => now(),
            ]);

            $user->notify(new TrainingEnrolled($enrollment));

            return $enrollment;
        });
    }

    public function complete(TrainingEnrollment $enrollment): TrainingEnrollment
    {
        if ($enrollment->completed_at !== null) {
            return $enrollment;
        }

        return DB::transaction(function () use ($enrollment): TrainingEnrollment {
            $enrollment->completed_at = now();

            $training = $enrollment->training()->with('certificateTemplate')->first();

            if ($training->certificate_template_id !== null) {
                $issue = $this->issueService->createDraft(
                    template: $training->certificateTemplate,
                    payload: [
                        'training_id' => $training->id,
                        'training_title' => $training->title_en,
                        'completed_at' => $enrollment->completed_at->toIso8601String(),
                    ],
                    actor: $this->systemActor(),
                    memberId: $enrollment->member_id,
                );

                $enrollment->certificate_issue_id = $issue->id;
            }

            $enrollment->save();

            $enrollment->user->notify(new TrainingCompleted($enrollment->fresh()));

            return $enrollment->fresh();
        });
    }

    private function systemActor(): AdminUser
    {
        return AdminUser::query()->orderBy('id')->firstOrFail();
    }
}
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Services/Training/TrainingEnrollmentServiceTest.php`
Expected: PASS (5 tests green)

- [ ] **Step 6: Commit**

```bash
git add app/Services/Training/TrainingEnrollmentService.php app/Notifications/TrainingEnrolled.php app/Notifications/TrainingCompleted.php tests/Feature/Services/Training/TrainingEnrollmentServiceTest.php
git commit -m "feat(training): add TrainingEnrollmentService with idempotent enroll/complete + auto-cert"
```

---

## Task 13: Mobile API — list categories and trainings (public/registered/member)

**Files:**
- Create: `web/app/Http/Controllers/Api/V1/Training/TrainingCategoryController.php`
- Create: `web/app/Http/Controllers/Api/V1/Training/TrainingController.php`
- Modify: `web/routes/tenant-api.php`
- Test: `tests/Feature/Api/V1/Training/TrainingApiTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Api/V1/Training/TrainingApiTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Training;

use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_endpoint_lists_active_categories(): void
    {
        TrainingCategory::factory()->create(['name_en' => 'Active', 'is_active' => true]);
        TrainingCategory::factory()->create(['name_en' => 'Hidden', 'is_active' => false]);

        $this->getJson('/api/v1/training/categories')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');
    }

    public function test_anonymous_sees_only_public_trainings(): void
    {
        Training::factory()->public()->create(['title_en' => 'Public Talk']);
        Training::factory()->registered()->create(['title_en' => 'Registered Only']);
        Training::factory()->create(['title_en' => 'Member Only', 'access_tier' => Training::TIER_MEMBER]);

        $response = $this->getJson('/api/v1/training')->assertOk();

        $titles = collect($response->json('data'))->pluck('title')->all();
        $this->assertSame(['Public Talk'], $titles);
    }

    public function test_logged_in_non_member_sees_public_and_registered(): void
    {
        Training::factory()->public()->create(['title_en' => 'Pub']);
        Training::factory()->registered()->create(['title_en' => 'Reg']);
        Training::factory()->create(['title_en' => 'Mem', 'access_tier' => Training::TIER_MEMBER]);

        Sanctum::actingAs(User::factory()->create());

        $titles = collect($this->getJson('/api/v1/training')->json('data'))
            ->pluck('title')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['Pub', 'Reg'], $titles);
    }

    public function test_member_sees_all_published_tiers(): void
    {
        Training::factory()->public()->create(['title_en' => 'Pub']);
        Training::factory()->registered()->create(['title_en' => 'Reg']);
        Training::factory()->create(['title_en' => 'Mem', 'access_tier' => Training::TIER_MEMBER]);

        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user->fresh());

        $titles = collect($this->getJson('/api/v1/training')->json('data'))
            ->pluck('title')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['Mem', 'Pub', 'Reg'], $titles);
    }

    public function test_show_endpoint_returns_materials_in_order(): void
    {
        $training = Training::factory()->public()->create(['slug' => 'demo-101']);
        $training->materials()->create(['type' => 'link', 'label_en' => 'B', 'url' => 'https://b', 'order_index' => 2]);
        $training->materials()->create(['type' => 'link', 'label_en' => 'A', 'url' => 'https://a', 'order_index' => 1]);

        $response = $this->getJson('/api/v1/training/demo-101')->assertOk();

        $labels = collect($response->json('data.materials'))->pluck('label')->all();
        $this->assertSame(['A', 'B'], $labels);
    }

    public function test_show_blocks_unauthorized_tier(): void
    {
        Training::factory()->registered()->create(['slug' => 'reg-only']);

        $this->getJson('/api/v1/training/reg-only')->assertForbidden();
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Api/V1/Training/TrainingApiTest.php`
Expected: FAIL — routes/controllers missing

- [ ] **Step 3: Create the category controller**

Create `app/Http/Controllers/Api/V1/Training/TrainingCategoryController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\TrainingCategory;
use App\Support\Api\Envelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', 'en');

        $categories = TrainingCategory::query()
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name' => $c->localizedName($locale),
                'description' => $c->localizedDescription($locale),
            ]);

        return Envelope::success($categories);
    }
}
```

If `Envelope` doesn't expose `success()`, check actual signature: `grep -nE "static function" app/Support/Api/Envelope.php` and use whatever helper matches. Adapt the return statement accordingly. (Same applies in every controller in this plan.)

- [ ] **Step 4: Create the training controller**

Create `app/Http/Controllers/Api/V1/Training/TrainingController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Services\Training\TrainingAccessService;
use App\Support\Api\Envelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    public function __construct(private TrainingAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', 'en');
        $user = $request->user();

        $tiersVisibleToCaller = $this->tiersVisibleTo($user);

        $query = Training::query()
            ->where('is_published', true)
            ->whereIn('access_tier', $tiersVisibleToCaller)
            ->orderBy('order_index')
            ->orderByDesc('published_at');

        if ($categoryId = $request->query('category_id')) {
            $query->where('training_category_id', $categoryId);
        }

        $items = $query->get()->map(fn (Training $t) => $this->serializeListing($t, $locale));

        return Envelope::success($items);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $locale = $request->query('lang', 'en');
        $training = Training::query()->where('slug', $slug)->firstOrFail();

        if (! $this->access->canView($request->user(), $training)) {
            abort(403);
        }

        $training->load('materials');

        return Envelope::success([
            'id' => $training->id,
            'slug' => $training->slug,
            'title' => $training->localizedTitle($locale),
            'summary' => $training->localizedSummary($locale),
            'description' => $training->localizedDescription($locale),
            'cover_image_url' => $training->cover_image_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($training->cover_image_path)
                : null,
            'access_tier' => $training->access_tier,
            'has_certificate' => $training->certificate_template_id !== null,
            'materials' => $training->materials->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'label' => $m->localizedLabel($locale),
                'file_url' => $m->file_path ? route('files.private', ['path' => $m->file_path]) : null,
                'url' => $m->url,
            ])->values(),
        ]);
    }

    private function tiersVisibleTo($user): array
    {
        if ($user === null) {
            return [Training::TIER_PUBLIC];
        }

        return $user->member()->exists()
            ? [Training::TIER_PUBLIC, Training::TIER_REGISTERED, Training::TIER_MEMBER]
            : [Training::TIER_PUBLIC, Training::TIER_REGISTERED];
    }

    private function serializeListing(Training $t, string $locale): array
    {
        return [
            'id' => $t->id,
            'slug' => $t->slug,
            'title' => $t->localizedTitle($locale),
            'summary' => $t->localizedSummary($locale),
            'access_tier' => $t->access_tier,
            'cover_image_url' => $t->cover_image_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($t->cover_image_path)
                : null,
        ];
    }
}
```

- [ ] **Step 5: Register routes**

In `routes/tenant-api.php`, add to the imports at the top:

```php
use App\Http\Controllers\Api\V1\Training\TrainingController as ApiTrainingController;
use App\Http\Controllers\Api\V1\Training\TrainingCategoryController as ApiTrainingCategoryController;
```

Inside the optional-auth group where other read endpoints live (look for the `Route::middleware('module:events')->group(...)` block around line 144 — add a sibling group), add:

```php
Route::middleware('module:training')->group(function (): void {
    Route::get('training/categories', [ApiTrainingCategoryController::class, 'index']);
    Route::get('training', [ApiTrainingController::class, 'index']);
    Route::get('training/{slug}', [ApiTrainingController::class, 'show']);
});
```

- [ ] **Step 6: Run tests**

Run: `php artisan test tests/Feature/Api/V1/Training/TrainingApiTest.php`
Expected: PASS (6 tests green)

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/V1/Training/ routes/tenant-api.php tests/Feature/Api/V1/Training/TrainingApiTest.php
git commit -m "feat(training): mobile API — list categories, list/show trainings with tier filtering"
```

---

## Task 14: Mobile API — enroll, complete, my-enrollments, certificate

**Files:**
- Create: `web/app/Http/Controllers/Api/V1/Training/TrainingEnrollmentController.php`
- Modify: `web/routes/tenant-api.php`
- Test: `tests/Feature/Api/V1/Training/TrainingEnrollmentApiTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Api/V1/Training/TrainingEnrollmentApiTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Training;

use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingEnrollmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_cannot_enroll(): void
    {
        $training = Training::factory()->public()->create();

        $this->postJson("/api/v1/training/{$training->slug}/enroll")
            ->assertStatus(401);
    }

    public function test_member_tier_blocks_non_member_enroll(): void
    {
        $training = Training::factory()->create(['access_tier' => Training::TIER_MEMBER]);

        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/training/{$training->slug}/enroll")
            ->assertForbidden();
    }

    public function test_registered_user_can_enroll_and_call_is_idempotent(): void
    {
        $training = Training::factory()->registered()->create();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();
        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();

        $this->assertSame(1, TrainingEnrollment::query()
            ->where('training_id', $training->id)
            ->where('user_id', $user->id)
            ->count());
    }

    public function test_complete_sets_completion_and_returns_certificate_link_when_template(): void
    {
        $template = CertificateTemplate::factory()->create();
        $training = Training::factory()->registered()->create(['certificate_template_id' => $template->id]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/training/{$training->slug}/enroll")->assertOk();
        $enrollment = TrainingEnrollment::query()->firstOrFail();

        $response = $this->postJson("/api/v1/training/enrollments/{$enrollment->id}/complete")
            ->assertOk();

        $this->assertNotNull($response->json('data.completed_at'));
        $this->assertNotNull($response->json('data.certificate_issue_id'));
    }

    public function test_my_enrollments_lists_only_current_user(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $training = Training::factory()->registered()->create();

        TrainingEnrollment::factory()->create(['user_id' => $me->id, 'training_id' => $training->id]);
        TrainingEnrollment::factory()->create(['user_id' => $other->id, 'training_id' => $training->id]);

        Sanctum::actingAs($me);

        $this->getJson('/api/v1/training/enrollments')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_complete_only_works_for_own_enrollment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $training = Training::factory()->registered()->create();
        $enrollment = TrainingEnrollment::factory()->create(['user_id' => $owner->id, 'training_id' => $training->id]);

        Sanctum::actingAs($other);

        $this->postJson("/api/v1/training/enrollments/{$enrollment->id}/complete")
            ->assertForbidden();
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Api/V1/Training/TrainingEnrollmentApiTest.php`
Expected: FAIL — controller and routes missing

- [ ] **Step 3: Create the controller**

Create `app/Http/Controllers/Api/V1/Training/TrainingEnrollmentController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Services\Training\TrainingAccessService;
use App\Services\Training\TrainingEnrollmentService;
use App\Support\Api\Envelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingEnrollmentController extends Controller
{
    public function __construct(
        private TrainingAccessService $access,
        private TrainingEnrollmentService $enrollment,
    ) {}

    public function store(Request $request, string $slug): JsonResponse
    {
        $training = Training::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if (! $this->access->canEnroll($user, $training)) {
            abort(403);
        }

        $enrollment = $this->enrollment->enroll($user, $training);

        return Envelope::success($this->serialize($enrollment));
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $enrollment = TrainingEnrollment::query()->findOrFail($id);

        if ($enrollment->user_id !== $request->user()->id) {
            abort(403);
        }

        $completed = $this->enrollment->complete($enrollment);

        return Envelope::success($this->serialize($completed));
    }

    public function index(Request $request): JsonResponse
    {
        $enrollments = TrainingEnrollment::query()
            ->where('user_id', $request->user()->id)
            ->with('training')
            ->latest('enrolled_at')
            ->get()
            ->map(fn (TrainingEnrollment $e) => $this->serialize($e));

        return Envelope::success($enrollments);
    }

    public function certificate(Request $request, int $id): JsonResponse
    {
        $enrollment = TrainingEnrollment::query()->findOrFail($id);

        if ($enrollment->user_id !== $request->user()->id) {
            abort(403);
        }
        if ($enrollment->certificate_issue_id === null) {
            abort(404);
        }

        $issue = $enrollment->certificateIssue()->with('file')->firstOrFail();

        return Envelope::success([
            'serial' => $issue->serial,
            'download_url' => $issue->file
                ? route('files.private', ['path' => $issue->file->path])
                : null,
        ]);
    }

    private function serialize(TrainingEnrollment $e): array
    {
        return [
            'id' => $e->id,
            'training_id' => $e->training_id,
            'training_slug' => $e->training?->slug,
            'enrolled_at' => optional($e->enrolled_at)->toIso8601String(),
            'completed_at' => optional($e->completed_at)->toIso8601String(),
            'certificate_issue_id' => $e->certificate_issue_id,
        ];
    }
}
```

- [ ] **Step 4: Register routes**

In `routes/tenant-api.php`, add import:

```php
use App\Http\Controllers\Api\V1\Training\TrainingEnrollmentController as ApiTrainingEnrollmentController;
```

Inside the **authenticated** routes group (look for the `Route::middleware(['auth:sanctum', ...])->group(...)` block near where event registration POST routes live, ~line 268), add:

```php
Route::middleware('module:training')->group(function (): void {
    Route::post('training/{slug}/enroll', [ApiTrainingEnrollmentController::class, 'store']);
    Route::post('training/enrollments/{id}/complete', [ApiTrainingEnrollmentController::class, 'complete']);
    Route::get('training/enrollments', [ApiTrainingEnrollmentController::class, 'index']);
    Route::get('training/enrollments/{id}/certificate', [ApiTrainingEnrollmentController::class, 'certificate']);
});
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Api/V1/Training/TrainingEnrollmentApiTest.php`
Expected: PASS (6 tests green)

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Training/TrainingEnrollmentController.php routes/tenant-api.php tests/Feature/Api/V1/Training/TrainingEnrollmentApiTest.php
git commit -m "feat(training): mobile API — enroll, complete, my-enrollments, certificate"
```

---

## Task 15: Register API endpoints in the API tester seeder

**Files:**
- Modify: `web/database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Database/Seeders/TrainingApiEndpointsSeededTest.php`

- [ ] **Step 1: Write the failing seeder-coverage test**

Create `tests/Feature/Database/Seeders/TrainingApiEndpointsSeededTest.php`:

```php
<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\ApiEndpoint;
use Database\Seeders\ApiEndpointDescriptionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingApiEndpointsSeededTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_training_endpoints_are_described(): void
    {
        $this->seed(ApiEndpointDescriptionsSeeder::class);

        $expected = [
            ['GET',  '/api/v1/training/categories'],
            ['GET',  '/api/v1/training'],
            ['GET',  '/api/v1/training/{slug}'],
            ['POST', '/api/v1/training/{slug}/enroll'],
            ['POST', '/api/v1/training/enrollments/{id}/complete'],
            ['GET',  '/api/v1/training/enrollments'],
            ['GET',  '/api/v1/training/enrollments/{id}/certificate'],
        ];

        foreach ($expected as [$method, $path]) {
            $this->assertTrue(
                ApiEndpoint::query()
                    ->where('method', $method)
                    ->where('path', $path)
                    ->exists(),
                "Missing seeded API endpoint: $method $path"
            );
        }
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Database/Seeders/TrainingApiEndpointsSeededTest.php`
Expected: FAIL — endpoints not registered

- [ ] **Step 3: Append entries to the seeder**

Open `database/seeders/ApiEndpointDescriptionsSeeder.php`. Find the seeded array (look for similar `events` entries — `grep -n "'/api/v1/events'" database/seeders/ApiEndpointDescriptionsSeeder.php`). Append, matching the existing schema exactly (column names, status flags, description style):

```php
// Training (Documents)
[
    'method' => 'GET',
    'path' => '/api/v1/training/categories',
    'description' => 'List active training categories.',
    'auth_required' => false,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'GET',
    'path' => '/api/v1/training',
    'description' => 'List published trainings visible to the caller (filtered by access tier). Optional ?category_id filter.',
    'auth_required' => false,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'GET',
    'path' => '/api/v1/training/{slug}',
    'description' => 'Show a training with materials. Returns 403 if caller cannot view the access tier.',
    'auth_required' => false,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'POST',
    'path' => '/api/v1/training/{slug}/enroll',
    'description' => 'Enroll the authenticated user in a training. Idempotent.',
    'auth_required' => true,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'POST',
    'path' => '/api/v1/training/enrollments/{id}/complete',
    'description' => 'Mark enrollment complete. Issues a certificate if the training has a template assigned.',
    'auth_required' => true,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'GET',
    'path' => '/api/v1/training/enrollments',
    'description' => 'List the authenticated user\'s enrollments with status and certificate links.',
    'auth_required' => true,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
[
    'method' => 'GET',
    'path' => '/api/v1/training/enrollments/{id}/certificate',
    'description' => 'Return a signed download URL for the issued certificate PDF.',
    'auth_required' => true,
    'request_schema' => null,
    'example_response' => null,
    'group' => 'Training',
],
```

(If the existing seeder uses different column names — e.g., `is_authenticated` instead of `auth_required` — match them. Run `head -60 database/seeders/ApiEndpointDescriptionsSeeder.php` and pattern-match an existing entry.)

- [ ] **Step 4: Run tests**

Run: `php artisan test tests/Feature/Database/Seeders/TrainingApiEndpointsSeededTest.php`
Expected: PASS

- [ ] **Step 5: Re-run all tests to confirm no regressions**

Run: `composer test -- --filter=Training`
Expected: All Training-related tests PASS

- [ ] **Step 6: Commit**

```bash
git add database/seeders/ApiEndpointDescriptionsSeeder.php tests/Feature/Database/Seeders/TrainingApiEndpointsSeededTest.php
git commit -m "feat(training): register training API endpoints in api tester seeder"
```

---

## Task 16: Admin Livewire — `CategoryTable` + `CategoryForm`

**Files:**
- Create: `web/app/Livewire/Admin/Training/CategoryTable.php`
- Create: `web/app/Livewire/Admin/Training/CategoryForm.php`
- Create: `web/resources/views/livewire/admin/training/category-table.blade.php`
- Create: `web/resources/views/livewire/admin/training/category-form.blade.php`
- Test: `tests/Feature/Livewire/Admin/Training/CategoryTableTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Livewire/Admin/Training/CategoryTableTest.php`:

```php
<?php

namespace Tests\Feature\Livewire\Admin\Training;

use App\Livewire\Admin\Training\CategoryForm;
use App\Livewire\Admin\Training\CategoryTable;
use App\Models\AdminUser;
use App\Models\TrainingCategory;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CategoryTableTest extends TestCase
{
    use RefreshDatabase;

    private function adminLogin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $this->actingAs($admin, 'admin');
        return $admin;
    }

    public function test_table_lists_categories(): void
    {
        $this->adminLogin();
        TrainingCategory::factory()->create(['name_en' => 'Alpha']);
        TrainingCategory::factory()->create(['name_en' => 'Beta']);

        Livewire::test(CategoryTable::class)
            ->assertSee('Alpha')
            ->assertSee('Beta');
    }

    public function test_form_creates_a_new_category_with_slug(): void
    {
        $this->adminLogin();

        Livewire::test(CategoryForm::class)
            ->set('name_en', 'New Topic')
            ->set('name_ne', 'नयाँ विषय')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('training_categories', [
            'name_en' => 'New Topic',
            'name_ne' => 'नयाँ विषय',
        ]);
    }

    public function test_form_validates_required_english_name(): void
    {
        $this->adminLogin();

        Livewire::test(CategoryForm::class)
            ->set('name_en', '')
            ->call('save')
            ->assertHasErrors(['name_en' => 'required']);
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/CategoryTableTest.php`
Expected: FAIL — Livewire components missing

- [ ] **Step 3: Create `CategoryTable`**

Create `app/Livewire/Admin/Training/CategoryTable.php`:

```php
<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\TrainingCategory;
use Livewire\Component;
use Livewire\WithPagination;

class CategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function deleteCategory(int $id): void
    {
        $cat = TrainingCategory::query()->findOrFail($id);
        if ($cat->trainings()->exists()) {
            $this->errorToast('Cannot delete: trainings still belong to this category.');
            return;
        }
        $cat->delete();
        $this->successToast('Category deleted.');
    }

    public function render()
    {
        return view('livewire.admin.training.category-table', [
            'categories' => TrainingCategory::query()
                ->orderBy('order_index')
                ->orderBy('id')
                ->paginate(20),
        ])->layout('layouts.admin');
    }
}
```

- [ ] **Step 4: Create `CategoryForm`**

Create `app/Livewire/Admin/Training/CategoryForm.php`:

```php
<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\TrainingCategory;
use Livewire\Attributes\Validate;
use Livewire\Component;

class CategoryForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;

    public ?int $categoryId = null;

    #[Validate('required|string|max:150')]
    public string $name_en = '';

    #[Validate('nullable|string|max:150')]
    public ?string $name_ne = null;

    #[Validate('nullable|string')]
    public ?string $description_en = null;

    #[Validate('nullable|string')]
    public ?string $description_ne = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $cat = TrainingCategory::query()->findOrFail($id);
            $this->categoryId = $cat->id;
            $this->fill($cat->only(['name_en', 'name_ne', 'description_en', 'description_ne', 'is_active']));
        }
    }

    public function save(): void
    {
        $validated = $this->validate();

        $data = $validated + [
            'slug' => $this->generateUniqueSlug(TrainingCategory::class, $this->name_en, $this->categoryId),
            'is_active' => $this->is_active,
        ];

        if ($this->categoryId) {
            TrainingCategory::query()->whereKey($this->categoryId)->update($data);
            $this->successToast('Category updated.');
        } else {
            $cat = TrainingCategory::query()->create($data);
            $this->categoryId = $cat->id;
            $this->successToast('Category created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.training.category-form')->layout('layouts.admin');
    }
}
```

- [ ] **Step 5: Create minimal Blade views**

Create `resources/views/livewire/admin/training/category-table.blade.php`:

```blade
<div class="p-6 bg-bg text-text">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-semibold">Training Categories</h1>
        <a href="{{ route('admin.training.categories.create') }}"
           class="px-3 py-2 bg-brand-primary text-white">+ New Category</a>
    </div>

    <table class="w-full text-sm">
        <thead class="text-text-muted">
            <tr>
                <th class="text-left py-2">Name</th>
                <th class="text-left py-2">Slug</th>
                <th class="text-left py-2">Active</th>
                <th class="text-left py-2">Trainings</th>
                <th class="py-2"></th>
            </tr>
        </thead>
        <tbody>
            @foreach($categories as $cat)
            <tr class="border-t border-border">
                <td class="py-2">{{ $cat->name_en }}</td>
                <td class="py-2 text-text-muted">{{ $cat->slug }}</td>
                <td class="py-2">{{ $cat->is_active ? 'Yes' : 'No' }}</td>
                <td class="py-2">{{ $cat->trainings()->count() }}</td>
                <td class="py-2 text-right">
                    <a href="{{ route('admin.training.categories.edit', $cat) }}"
                       class="text-text-muted hover:text-text">Edit</a>
                    <button wire:click="deleteCategory({{ $cat->id }})"
                            wire:confirm="Delete this category?"
                            class="text-text-muted hover:text-text ml-2">Delete</button>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-4">{{ $categories->links() }}</div>
</div>
```

Create `resources/views/livewire/admin/training/category-form.blade.php`:

```blade
<form wire:submit="save" class="p-6 bg-bg text-text max-w-2xl">
    <h1 class="text-xl font-semibold mb-4">
        {{ $categoryId ? 'Edit Category' : 'New Category' }}
    </h1>

    <label class="block text-text-muted text-xs uppercase mb-1">Name (English)</label>
    <input wire:model="name_en" class="w-full border border-border bg-bg px-3 py-2 mb-3">
    @error('name_en') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror

    <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Name (Nepali)</label>
    <input wire:model="name_ne" class="w-full border border-border bg-bg px-3 py-2 mb-3">

    <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Description (English)</label>
    <textarea wire:model="description_en" class="w-full border border-border bg-bg px-3 py-2 mb-3" rows="3"></textarea>

    <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Description (Nepali)</label>
    <textarea wire:model="description_ne" class="w-full border border-border bg-bg px-3 py-2 mb-3" rows="3"></textarea>

    <label class="inline-flex items-center mt-3">
        <input type="checkbox" wire:model="is_active" class="mr-2"> Active
    </label>

    <div class="mt-6">
        <button type="submit" class="px-4 py-2 bg-brand-primary text-white">Save</button>
        <a href="{{ route('admin.training.categories') }}" class="ml-2 text-text-muted">Cancel</a>
    </div>
</form>
```

- [ ] **Step 6: Run tests**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/CategoryTableTest.php`
Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/Training/Category*.php resources/views/livewire/admin/training/category-*.blade.php tests/Feature/Livewire/Admin/Training/CategoryTableTest.php
git commit -m "feat(training): admin Livewire — category table + form"
```

---

## Task 17: Admin Livewire — `TrainingTable` + `TrainingForm` with materials repeater

**Files:**
- Create: `web/app/Livewire/Admin/Training/TrainingTable.php`
- Create: `web/app/Livewire/Admin/Training/TrainingForm.php`
- Create: `web/resources/views/livewire/admin/training/training-table.blade.php`
- Create: `web/resources/views/livewire/admin/training/training-form.blade.php`
- Test: `tests/Feature/Livewire/Admin/Training/TrainingFormTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Livewire/Admin/Training/TrainingFormTest.php`:

```php
<?php

namespace Tests\Feature\Livewire\Admin\Training;

use App\Livewire\Admin\Training\TrainingForm;
use App\Livewire\Admin\Training\TrainingTable;
use App\Models\AdminUser;
use App\Models\Training;
use App\Models\TrainingCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrainingFormTest extends TestCase
{
    use RefreshDatabase;

    private function adminLogin(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
    }

    public function test_table_lists_trainings(): void
    {
        $this->adminLogin();
        Training::factory()->create(['title_en' => 'Aaa']);

        Livewire::test(TrainingTable::class)->assertSee('Aaa');
    }

    public function test_form_creates_training_with_materials(): void
    {
        $this->adminLogin();
        Storage::fake('tenant');
        $cat = TrainingCategory::factory()->create();

        Livewire::test(TrainingForm::class)
            ->set('training_category_id', $cat->id)
            ->set('title_en', 'My Training')
            ->set('access_tier', 'registered')
            ->set('materials', [
                ['type' => 'link', 'label_en' => 'YT', 'url' => 'https://example.com', 'file_upload' => null, 'order_index' => 1],
                ['type' => 'link', 'label_en' => 'Docs', 'url' => 'https://docs.example.com', 'file_upload' => null, 'order_index' => 2],
            ])
            ->set('is_published', true)
            ->call('save')
            ->assertHasNoErrors();

        $training = Training::query()->where('title_en', 'My Training')->firstOrFail();
        $this->assertSame(2, $training->materials()->count());
    }

    public function test_form_requires_title(): void
    {
        $this->adminLogin();
        $cat = TrainingCategory::factory()->create();

        Livewire::test(TrainingForm::class)
            ->set('training_category_id', $cat->id)
            ->set('title_en', '')
            ->call('save')
            ->assertHasErrors(['title_en' => 'required']);
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/TrainingFormTest.php`
Expected: FAIL — components missing

- [ ] **Step 3: Create `TrainingTable`**

Create `app/Livewire/Admin/Training/TrainingTable.php`:

```php
<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Training;
use Livewire\Component;
use Livewire\WithPagination;

class TrainingTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public ?string $search = null;

    public function deleteTraining(int $id): void
    {
        Training::query()->findOrFail($id)->delete();
        $this->successToast('Training deleted.');
    }

    public function render()
    {
        $trainings = Training::query()
            ->with('category')
            ->when($this->search, fn ($q) => $q->where('title_en', 'like', "%{$this->search}%"))
            ->orderBy('order_index')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.training.training-table', compact('trainings'))
            ->layout('layouts.admin');
    }
}
```

- [ ] **Step 4: Create `TrainingForm`**

Create `app/Livewire/Admin/Training/TrainingForm.php`:

```php
<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CertificateTemplate;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\TrainingMaterial;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class TrainingForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?int $trainingId = null;

    #[Validate('required|exists:training_categories,id')]
    public ?int $training_category_id = null;

    #[Validate('required|string|max:200')]
    public string $title_en = '';

    #[Validate('nullable|string|max:200')]
    public ?string $title_ne = null;

    #[Validate('nullable|string|max:500')]
    public ?string $summary_en = null;

    #[Validate('nullable|string|max:500')]
    public ?string $summary_ne = null;

    #[Validate('nullable|string')]
    public ?string $description_en = null;

    #[Validate('nullable|string')]
    public ?string $description_ne = null;

    #[Validate('nullable|image|max:5120')]
    public $cover_image = null;

    public ?string $cover_image_path = null;

    #[Validate('required|in:public,registered,member')]
    public string $access_tier = 'member';

    #[Validate('nullable|exists:certificate_templates,id')]
    public ?int $certificate_template_id = null;

    public bool $is_published = false;

    /** @var array<int, array{type:string, label_en:string, url:?string, file_upload:mixed, file_path:?string, order_index:int}> */
    public array $materials = [];

    public function mount(?int $id = null): void
    {
        if ($id) {
            $t = Training::query()->with('materials')->findOrFail($id);
            $this->trainingId = $t->id;
            $this->fill($t->only([
                'training_category_id', 'title_en', 'title_ne',
                'summary_en', 'summary_ne', 'description_en', 'description_ne',
                'cover_image_path', 'access_tier', 'certificate_template_id', 'is_published',
            ]));
            $this->materials = $t->materials->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'label_en' => $m->label_en,
                'url' => $m->url,
                'file_path' => $m->file_path,
                'file_upload' => null,
                'order_index' => $m->order_index,
            ])->all();
        }
    }

    public function addLinkRow(): void
    {
        $this->materials[] = [
            'type' => 'link',
            'label_en' => '',
            'url' => '',
            'file_path' => null,
            'file_upload' => null,
            'order_index' => count($this->materials) + 1,
        ];
    }

    public function addFileRow(): void
    {
        $this->materials[] = [
            'type' => 'file',
            'label_en' => '',
            'url' => null,
            'file_path' => null,
            'file_upload' => null,
            'order_index' => count($this->materials) + 1,
        ];
    }

    public function removeMaterial(int $index): void
    {
        array_splice($this->materials, $index, 1);
    }

    public function save(): void
    {
        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            if ($this->cover_image) {
                $this->cover_image_path = $this->cover_image->store('tenant/training', 'public');
            }

            $payload = collect($validated)
                ->except(['materials', 'cover_image'])
                ->all();

            $payload['slug'] = $this->generateUniqueSlug(Training::class, $this->title_en, $this->trainingId);
            $payload['cover_image_path'] = $this->cover_image_path;
            $payload['published_at'] = $this->is_published ? now() : null;
            $payload['is_published'] = $this->is_published;

            $training = $this->trainingId
                ? tap(Training::query()->findOrFail($this->trainingId))->update($payload)
                : Training::query()->create($payload);

            $this->trainingId = $training->id;

            $training->materials()->delete();
            foreach ($this->materials as $i => $row) {
                $filePath = $row['file_path'] ?? null;
                if (($row['type'] ?? null) === 'file' && ! empty($row['file_upload'])) {
                    $filePath = $row['file_upload']->store('tenant/training/materials', 'public');
                }

                TrainingMaterial::query()->create([
                    'training_id' => $training->id,
                    'type' => $row['type'],
                    'label_en' => $row['label_en'] ?? '',
                    'url' => $row['type'] === 'link' ? ($row['url'] ?? null) : null,
                    'file_path' => $row['type'] === 'file' ? $filePath : null,
                    'order_index' => $row['order_index'] ?? $i + 1,
                ]);
            }
        });

        $this->successToast('Training saved.');
    }

    public function render()
    {
        return view('livewire.admin.training.training-form', [
            'categories' => TrainingCategory::query()->orderBy('name_en')->get(),
            'certificateTemplates' => CertificateTemplate::query()->orderBy('name')->get(),
        ])->layout('layouts.admin');
    }
}
```

- [ ] **Step 5: Create the Blade views**

Create `resources/views/livewire/admin/training/training-table.blade.php`:

```blade
<div class="p-6 bg-bg text-text">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-semibold">Trainings</h1>
        <a href="{{ route('admin.training.create') }}" class="px-3 py-2 bg-brand-primary text-white">+ New Training</a>
    </div>

    <input wire:model.live.debounce.300ms="search" placeholder="Search title..."
           class="w-full border border-border bg-bg px-3 py-2 mb-4 max-w-sm">

    <table class="w-full text-sm">
        <thead class="text-text-muted">
            <tr>
                <th class="text-left py-2">Title</th>
                <th class="text-left py-2">Category</th>
                <th class="text-left py-2">Tier</th>
                <th class="text-left py-2">Published</th>
                <th class="py-2"></th>
            </tr>
        </thead>
        <tbody>
            @foreach($trainings as $t)
            <tr class="border-t border-border">
                <td class="py-2">{{ $t->title_en }}</td>
                <td class="py-2 text-text-muted">{{ $t->category?->name_en }}</td>
                <td class="py-2">{{ $t->access_tier }}</td>
                <td class="py-2">{{ $t->is_published ? 'Yes' : 'No' }}</td>
                <td class="py-2 text-right">
                    <a href="{{ route('admin.training.edit', $t) }}" class="text-text-muted hover:text-text">Edit</a>
                    <a href="{{ route('admin.training.enrollments', $t) }}" class="text-text-muted hover:text-text ml-3">Enrollments</a>
                    <button wire:click="deleteTraining({{ $t->id }})" wire:confirm="Delete?" class="text-text-muted hover:text-text ml-3">Delete</button>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <div class="mt-4">{{ $trainings->links() }}</div>
</div>
```

Create `resources/views/livewire/admin/training/training-form.blade.php`:

```blade
<form wire:submit="save" class="p-6 bg-bg text-text">
    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">

        <div>
            <h1 class="text-xl font-semibold mb-4">
                {{ $trainingId ? 'Edit Training' : 'New Training' }}
            </h1>

            <label class="block text-text-muted text-xs uppercase mb-1">Title (English)</label>
            <input wire:model="title_en" class="w-full border border-border bg-bg px-3 py-2 mb-1">
            @error('title_en') <p class="text-red-600 text-xs mb-2">{{ $message }}</p> @enderror

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Title (Nepali)</label>
            <input wire:model="title_ne" class="w-full border border-border bg-bg px-3 py-2 mb-3">

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Summary (English)</label>
            <input wire:model="summary_en" class="w-full border border-border bg-bg px-3 py-2 mb-3">

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Summary (Nepali)</label>
            <input wire:model="summary_ne" class="w-full border border-border bg-bg px-3 py-2 mb-3">

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Description (English)</label>
            <textarea wire:model="description_en" rows="5" class="w-full border border-border bg-bg px-3 py-2 mb-3"></textarea>

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Description (Nepali)</label>
            <textarea wire:model="description_ne" rows="5" class="w-full border border-border bg-bg px-3 py-2 mb-3"></textarea>

            <h2 class="text-text-muted text-xs uppercase mt-6 mb-2">Materials</h2>
            <div class="border border-border">
                @foreach($materials as $i => $row)
                    <div class="flex items-center gap-3 p-3 border-b border-border last:border-b-0" wire:key="material-{{ $i }}">
                        <span class="text-text-muted text-xs uppercase">{{ $row['type'] }}</span>
                        <input wire:model="materials.{{ $i }}.label_en" placeholder="Label"
                               class="flex-1 border border-border bg-bg px-2 py-1">
                        @if($row['type'] === 'link')
                            <input wire:model="materials.{{ $i }}.url" placeholder="https://..."
                                   class="flex-[2] border border-border bg-bg px-2 py-1">
                        @else
                            <input type="file" wire:model="materials.{{ $i }}.file_upload"
                                   class="flex-[2] text-xs">
                            @if($row['file_path'])
                                <span class="text-text-muted text-xs">existing</span>
                            @endif
                        @endif
                        <button type="button" wire:click="removeMaterial({{ $i }})"
                                class="text-text-muted hover:text-text">Remove</button>
                    </div>
                @endforeach
            </div>
            <div class="flex gap-2 mt-3">
                <button type="button" wire:click="addFileRow" class="px-3 py-2 border border-border">+ Add File</button>
                <button type="button" wire:click="addLinkRow" class="px-3 py-2 border border-border">+ Add Link</button>
            </div>
        </div>

        <div>
            <label class="block text-text-muted text-xs uppercase mb-1">Category</label>
            <select wire:model="training_category_id" class="w-full border border-border bg-bg px-3 py-2 mb-3">
                <option value="">— Choose —</option>
                @foreach($categories as $c)
                    <option value="{{ $c->id }}">{{ $c->name_en }}</option>
                @endforeach
            </select>

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Access tier</label>
            <div class="flex flex-col gap-1 mb-3">
                <label class="inline-flex items-center"><input type="radio" wire:model="access_tier" value="public" class="mr-2"> Public</label>
                <label class="inline-flex items-center"><input type="radio" wire:model="access_tier" value="registered" class="mr-2"> Registered</label>
                <label class="inline-flex items-center"><input type="radio" wire:model="access_tier" value="member" class="mr-2"> Member</label>
            </div>

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Certificate template</label>
            <select wire:model="certificate_template_id" class="w-full border border-border bg-bg px-3 py-2 mb-3">
                <option value="">— None —</option>
                @foreach($certificateTemplates as $tpl)
                    <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                @endforeach
            </select>

            <label class="block text-text-muted text-xs uppercase mb-1 mt-3">Cover image</label>
            <input type="file" wire:model="cover_image" class="text-xs mb-3">
            @if($cover_image_path)
                <p class="text-text-muted text-xs mb-3">Current: {{ $cover_image_path }}</p>
            @endif

            <label class="inline-flex items-center mt-2">
                <input type="checkbox" wire:model="is_published" class="mr-2"> Published
            </label>

            <button type="submit" class="mt-6 w-full px-4 py-2 bg-brand-primary text-white">Save</button>
        </div>
    </div>
</form>
```

- [ ] **Step 6: Run tests**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/TrainingFormTest.php`
Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Admin/Training/Training*.php resources/views/livewire/admin/training/training-*.blade.php tests/Feature/Livewire/Admin/Training/TrainingFormTest.php
git commit -m "feat(training): admin Livewire — training table + form (with materials repeater)"
```

---

## Task 18: Admin Livewire — `EnrollmentTable`

**Files:**
- Create: `web/app/Livewire/Admin/Training/EnrollmentTable.php`
- Create: `web/resources/views/livewire/admin/training/enrollment-table.blade.php`
- Test: `tests/Feature/Livewire/Admin/Training/EnrollmentTableTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Livewire\Admin\Training;

use App\Livewire\Admin\Training\EnrollmentTable;
use App\Models\AdminUser;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class EnrollmentTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_enrollments_for_a_training_only(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $training = Training::factory()->create();
        $other = Training::factory()->create();
        $user = User::factory()->create(['name' => 'Alice']);
        TrainingEnrollment::factory()->create(['training_id' => $training->id, 'user_id' => $user->id]);
        TrainingEnrollment::factory()->create(['training_id' => $other->id]);

        Livewire::test(EnrollmentTable::class, ['trainingId' => $training->id])
            ->assertSee('Alice')
            ->assertSet('enrollments.0.training_id', $training->id);
    }

    public function test_filter_completed_only(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $training = Training::factory()->create();
        TrainingEnrollment::factory()->create(['training_id' => $training->id, 'completed_at' => null]);
        TrainingEnrollment::factory()->completed()->create(['training_id' => $training->id]);

        Livewire::test(EnrollmentTable::class, ['trainingId' => $training->id])
            ->set('filter', 'completed')
            ->assertCount('enrollments', 1);
    }
}
```

- [ ] **Step 2: Verify failures**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/EnrollmentTableTest.php`
Expected: FAIL

- [ ] **Step 3: Create the component**

```php
<?php

namespace App\Livewire\Admin\Training;

use App\Models\Training;
use App\Models\TrainingEnrollment;
use Livewire\Component;
use Livewire\WithPagination;

class EnrollmentTable extends Component
{
    use WithPagination;

    public int $trainingId;
    public string $filter = 'all'; // all | completed | pending

    public Training $training;

    public function mount(int $trainingId): void
    {
        $this->trainingId = $trainingId;
        $this->training = Training::query()->findOrFail($trainingId);
    }

    public function render()
    {
        $enrollments = TrainingEnrollment::query()
            ->where('training_id', $this->trainingId)
            ->with(['user', 'member', 'certificateIssue.file'])
            ->when($this->filter === 'completed', fn ($q) => $q->whereNotNull('completed_at'))
            ->when($this->filter === 'pending', fn ($q) => $q->whereNull('completed_at'))
            ->latest('enrolled_at')
            ->paginate(50);

        return view('livewire.admin.training.enrollment-table', compact('enrollments'))
            ->layout('layouts.admin');
    }
}
```

- [ ] **Step 4: Create the view**

```blade
<div class="p-6 bg-bg text-text">
    <h1 class="text-xl font-semibold mb-1">{{ $training->title_en }} — Enrollments</h1>
    <a href="{{ route('admin.training.edit', $training) }}" class="text-text-muted hover:text-text text-sm">← Back to training</a>

    <div class="mt-4 mb-3 flex gap-2">
        <button wire:click="$set('filter', 'all')" class="px-3 py-1 border border-border {{ $filter === 'all' ? 'bg-brand-primary text-white' : '' }}">All</button>
        <button wire:click="$set('filter', 'completed')" class="px-3 py-1 border border-border {{ $filter === 'completed' ? 'bg-brand-primary text-white' : '' }}">Completed</button>
        <button wire:click="$set('filter', 'pending')" class="px-3 py-1 border border-border {{ $filter === 'pending' ? 'bg-brand-primary text-white' : '' }}">Pending</button>
    </div>

    <table class="w-full text-sm">
        <thead class="text-text-muted">
            <tr>
                <th class="text-left py-2">User</th>
                <th class="text-left py-2">Member code</th>
                <th class="text-left py-2">Enrolled</th>
                <th class="text-left py-2">Completed</th>
                <th class="text-left py-2">Certificate</th>
            </tr>
        </thead>
        <tbody>
            @foreach($enrollments as $e)
            <tr class="border-t border-border">
                <td class="py-2">{{ $e->user?->name }}</td>
                <td class="py-2 text-text-muted">{{ $e->member?->member_code ?? '—' }}</td>
                <td class="py-2">{{ $e->enrolled_at?->diffForHumans() }}</td>
                <td class="py-2">{{ $e->completed_at?->diffForHumans() ?? '—' }}</td>
                <td class="py-2">
                    @if($e->certificateIssue?->file)
                        <a href="{{ route('files.private', ['path' => $e->certificateIssue->file->path]) }}" class="text-text-muted hover:text-text">Download</a>
                    @else
                        —
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-4">{{ $enrollments->links() }}</div>
</div>
```

- [ ] **Step 5: Run tests**

Run: `php artisan test tests/Feature/Livewire/Admin/Training/EnrollmentTableTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Training/EnrollmentTable.php resources/views/livewire/admin/training/enrollment-table.blade.php tests/Feature/Livewire/Admin/Training/EnrollmentTableTest.php
git commit -m "feat(training): admin Livewire — read-only enrollments table per training"
```

---

## Task 19: Admin routes + sidebar nav

**Files:**
- Modify: `web/routes/tenant-web.php`
- Modify: navigation registry (locate via grep — see Step 1)

- [ ] **Step 1: Locate the admin navigation registry**

```bash
grep -rnE "Notes|notices|Mailbox" app/Support/Theme app/Http app/View app/Providers --include="*.php" | grep -i "nav\|sidebar\|menu" | head -10
```

Identify the file (likely `app/Support/Theme/Navigation.php` or a config). Note the path for Step 4.

- [ ] **Step 2: Add admin routes to `routes/tenant-web.php`**

Add imports near the other Livewire admin imports:

```php
use App\Livewire\Admin\Training\CategoryForm as TrainingCategoryForm;
use App\Livewire\Admin\Training\CategoryTable as TrainingCategoryTable;
use App\Livewire\Admin\Training\EnrollmentTable as TrainingEnrollmentTable;
use App\Livewire\Admin\Training\TrainingForm as AdminTrainingForm;
use App\Livewire\Admin\Training\TrainingTable as AdminTrainingTable;
```

Inside the admin-authenticated route group (same one that has `/admin/certificates/...`), add:

```php
Route::middleware('module:training')->prefix('admin/training')->name('admin.training.')->group(function (): void {
    Route::get('/', AdminTrainingTable::class)->name('index');
    Route::get('/create', AdminTrainingForm::class)->name('create');
    Route::get('/{training}/edit', AdminTrainingForm::class)->name('edit');
    Route::get('/{training}/enrollments', TrainingEnrollmentTable::class)->name('enrollments');

    Route::get('/categories', TrainingCategoryTable::class)->name('categories');
    Route::get('/categories/create', TrainingCategoryForm::class)->name('categories.create');
    Route::get('/categories/{trainingCategory}/edit', TrainingCategoryForm::class)->name('categories.edit');
});
```

In each Livewire component, ensure `mount(Training $training)` / `mount(TrainingCategory $trainingCategory)` accepts the bound model and sets `$trainingId` / `$categoryId` accordingly. Add to `TrainingForm::mount`:

```php
public function mount(?Training $training = null): void
{
    if ($training?->exists) {
        // load from $training
    }
    // ... existing id-based load
}
```

(Adapt this small piece to whichever style the codebase uses — check `EventForm::mount` for the pattern.)

- [ ] **Step 3: Smoke-test routes**

```bash
php artisan route:list --columns=Method,URI,Name | grep training
```
Expected: 11 routes (7 API + 4 admin web + 3 category) — exact count depends on your final wiring. Verify each entry exists.

- [ ] **Step 4: Add Training to admin nav**

Open the file located in Step 1 and add an entry near the Certificates/IDs section:

```php
// Pseudo-code — adjust to the file's actual structure
[
    'key' => 'training',
    'label' => 'Training',
    'icon' => 'academic-cap',
    'route' => 'admin.training.index',
    'module' => 'training',
    'permission' => 'training.manage',
    'children' => [
        ['label' => 'Programs', 'route' => 'admin.training.index'],
        ['label' => 'Categories', 'route' => 'admin.training.categories'],
    ],
],
```

Make sure the entry is gated by `module:training` so it only shows when the module is installed for the tenant.

- [ ] **Step 5: Run the full Training test suite**

```bash
composer test -- --filter=Training
```
Expected: ALL training tests pass.

- [ ] **Step 6: Commit**

```bash
git add routes/tenant-web.php app/Support/Theme/Navigation.php  # adjust path
git commit -m "feat(training): wire admin routes + sidebar navigation"
```

---

## Task 20: Permissions seeding (if RBAC requires it)

**Files:**
- Modify: existing `RolesAndPermissionsSeeder.php`

- [ ] **Step 1: Locate the seeder**

```bash
grep -nE "certificates\.manage|certificates\.design" database/seeders/RolesAndPermissionsSeeder.php
```

- [ ] **Step 2: Add training permissions**

Adjacent to the certificates permission entries, add:

```php
'training.manage' => 'Manage training programs and enrollments',
```

If the seeder also assigns permissions to a default admin role, add `training.manage` to that role's assignments too.

- [ ] **Step 3: Re-seed and verify**

```bash
php artisan db:seed --class=RolesAndPermissionsSeeder
```
Expected: no errors; admin users with the relevant role get the new permission.

- [ ] **Step 4: Commit**

```bash
git add database/seeders/RolesAndPermissionsSeeder.php
git commit -m "feat(training): add training.manage permission"
```

---

## Task 21: Open the PR

- [ ] **Step 1: Push branch**

```bash
git push -u origin feature/training-module
```

- [ ] **Step 2: Open the PR**

```bash
gh pr create --title "feat: training module (admin + mobile API + certs)" --body "$(cat <<'EOF'
## Summary
- Adds a new tenant-scoped Training module: programs, categories, mixed file+link materials, single-click enrollment, single-click completion, auto-issued completion certificates via existing Certificates module.
- Three access tiers per training: public / registered / member.
- Mobile API: 7 endpoints under /api/v1/training/*, all registered in the API tester seeder.
- Admin Livewire: programs table + editor (with materials repeater), categories, read-only enrollments view.

Spec: docs/superpowers/specs/2026-05-12-training-module-design.md
Plan: docs/superpowers/plans/2026-05-12-training-module.md

## Test plan
- [ ] composer test passes
- [ ] Install the module on a staging tenant via App Store (Certificates is the prerequisite)
- [ ] Create a category, a training with both file and link materials, publish it
- [ ] On mobile (or via API tester) enroll → complete → download certificate
- [ ] Verify each /api/v1/training/* endpoint via the multi-tenant API tester (all 7 green)
- [ ] Confirm the Training section appears in the admin sidebar only when installed

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

- [ ] **Step 3: Capture PR URL**

Return the URL for the user to see.

---

## Task 22: Post-merge manual acceptance (post-deploy)

After PR merge + production deploy, walk these in order on the live tenant (matches the user's standing rule):

- [ ] **Admin walkthrough**: install module → create category → create training with one file material and one link material → publish.
- [ ] **API tester walkthrough**: run all 7 `/api/v1/training/*` endpoints against the live tenant. All should be green. Save fixtures.
- [ ] **End-to-end mobile**: log in as a test member on the mobile app → browse training → enroll → mark complete → confirm certificate downloads.
- [ ] **Access-tier matrix**: anonymous mobile user sees only public; registered non-member sees public+registered; member sees all three.
- [ ] **Plan gating sanity**: confirm tenants without `documents` plan capability get 403 on training API endpoints (existing CheckModuleEnabled behavior).

---

## Self-Review (run after all tasks above are written)

**Spec coverage:**
- ✅ Module registry entry — Task 2
- ✅ Four tables — Tasks 3–6
- ✅ Four models + factories — Tasks 7–10
- ✅ TrainingAccessService — Task 11
- ✅ TrainingEnrollmentService — Task 12
- ✅ Notifications — Task 12 (created alongside the service)
- ✅ Mobile API (7 endpoints) — Tasks 13–14
- ✅ API tester seeder sync — Task 15
- ✅ Admin Livewire (categories, trainings, enrollments) — Tasks 16–18
- ✅ Admin routes + nav — Task 19
- ✅ Permissions — Task 20
- ✅ PR open + post-deploy acceptance — Tasks 21–22

**Known assumptions to verify during implementation:**
- The exact column names in `api_endpoints` (the table backing `ApiEndpointDescriptionsSeeder`) — match what the seeder already writes; the plan instructs the implementer to grep and pattern-match.
- The Envelope API helper signature — same instruction.
- The admin navigation registry file location — Task 19 Step 1 locates it via grep.
- `CertificateTemplate` factory exists — if not, add a thin factory in Task 12 (template factories typically already exist for the existing cert tests).

These are intentional small unknowns the implementer can resolve in 60 seconds without ambiguity. None of them block design correctness.
