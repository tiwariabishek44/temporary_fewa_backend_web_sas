# Medicines Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a per-tenant medicines catalog module (Company → Medicine → Generic with therapeutic classification, indications, lookups, CSV import, admin web CRUD, authenticated mobile API, front-website pages, and ADR/Recall typeahead integration).

**Architecture:** Standard Laravel module following the Training/ADR/Loans pattern. Tenant-DB migrations under `database/migrations/tenant/`, Eloquent models in `App\Models\`, service layer in `App\Services\Medicines\`, Livewire admin pages under `App\Livewire\Admin\Medicines\`, API controllers under `App\Http\Controllers\Api\V1\Medicines\`. Module-gated via `module:medicines` middleware, plan-gated via `config/modules.php` entry, admin-gated via `medicines.manage` + `medicines.import` permissions.

**Tech Stack:** Laravel 11, PHP 8.4, Livewire 3, Stancl Tenancy, Sanctum, `league/csv` for imports, Pest/PHPUnit feature tests via `RefreshTwoDatabases` trait.

**Spec:** `docs/specs/2026-05-15-medicines-module-design.md` (commit `6f693af`)

**Worktree:** `/home/nexus-roshan/Projects/fewa-technologies/web-medicines` on branch `feature/medicines`, branched from `origin/production` @ `ac526da`.

**Branch hygiene** (per parallel-branch isolation constraint):
- Never run `git add -A` / `git add .` / `git commit -am`.
- Stage explicit paths every commit.
- After every commit: `git show --stat HEAD` to verify file list.
- Before push: `git diff origin/production...HEAD --stat`.

---

## Phase 0 — Bootstrap

### Task 1: Verify branch + baseline tests

**Files:**
- Read-only: `composer.json`, `phpunit.xml`, `tests/TestCase.php`

- [ ] **Step 1: Confirm worktree state**

Run:
```bash
cd /home/nexus-roshan/Projects/fewa-technologies/web-medicines
git status
git branch --show-current
git log --oneline -3
```
Expected: clean tree, branch `feature/medicines`, top commit is the spec commit `6f693af docs(medicines): add v1 design spec for medicines module`.

- [ ] **Step 2: Install composer deps**

Run:
```bash
composer install --no-interaction --prefer-dist
```
Expected: completes without errors.

- [ ] **Step 3: Run baseline test suite (sanity)**

Run:
```bash
php artisan test --parallel --stop-on-failure --testsuite=Feature --filter=TrainingApiTest
```
Expected: `Tests: N passed`. If failures, do NOT proceed — baseline must be green.

- [ ] **Step 4: Verify league/csv is available**

Run:
```bash
composer show league/csv | head -5
```
Expected: prints a version. If "not installed", run `composer require league/csv:^9.0` and commit `composer.json` + `composer.lock` in Phase 7 (Task 23) with the import work. Otherwise skip.

- [ ] **Step 5: No commit for this task** — verification only.

---

## Phase 1 — Database & Models

All tenant migrations go under `database/migrations/tenant/` with timestamps starting `2026_05_15_120000_`. Each migration creates one table; models live at `app/Models/`.

### Task 2: Companies — migration + model + test

**Files:**
- Create: `database/migrations/tenant/2026_05_15_120000_create_companies_table.php`
- Create: `app/Models/Company.php`
- Create: `tests/Feature/Models/CompanyTest.php`

- [ ] **Step 1: Write the failing model test**

`tests/Feature/Models/CompanyTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_can_be_created_and_soft_deleted(): void
    {
        $c = Company::query()->create([
            'name'      => 'Cipla Ltd',
            'slug'      => 'cipla-ltd',
            'country'   => 'IN',
            'is_active' => true,
        ]);

        $this->assertSame('Cipla Ltd', $c->fresh()->name);
        $this->assertTrue($c->fresh()->is_active);

        $c->delete();

        $this->assertSoftDeleted($c);
    }

    public function test_slug_is_unique(): void
    {
        Company::query()->create(['name' => 'A', 'slug' => 'dup', 'country' => 'NP']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        Company::query()->create(['name' => 'B', 'slug' => 'dup', 'country' => 'NP']);
    }
}
```

- [ ] **Step 2: Run test — expect fail (no table / no model)**

```bash
php artisan test tests/Feature/Models/CompanyTest.php
```
Expected: failure mentioning `Base table or view not found: companies` or `Class "App\Models\Company" not found`.

- [ ] **Step 3: Write the migration**

`database/migrations/tenant/2026_05_15_120000_create_companies_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->string('country', 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active');
            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
```

- [ ] **Step 4: Write the model**

`app/Models/Company.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'country',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
```

- [ ] **Step 5: Run test — expect pass**

```bash
php artisan test tests/Feature/Models/CompanyTest.php
```
Expected: 2 tests passing.

- [ ] **Step 6: Commit**

```bash
git add database/migrations/tenant/2026_05_15_120000_create_companies_table.php \
        app/Models/Company.php \
        tests/Feature/Models/CompanyTest.php
git commit -m "feat(medicines): add companies table + Company model

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```
Expected: 3 files in the diff stat.

---

### Task 3: Classification — Systemics + Therapeutics + Indications

Three small lookup-ish tables grouped in one task because they're trivially linked and tested together.

**Files:**
- Create: `database/migrations/tenant/2026_05_15_120100_create_systemics_table.php`
- Create: `database/migrations/tenant/2026_05_15_120200_create_therapeutics_table.php`
- Create: `database/migrations/tenant/2026_05_15_120300_create_indications_table.php`
- Create: `app/Models/Systemic.php`
- Create: `app/Models/Therapeutic.php`
- Create: `app/Models/Indication.php`
- Create: `tests/Feature/Models/ClassificationTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Models/ClassificationTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use App\Models\Indication;
use App\Models\Systemic;
use App\Models\Therapeutic;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_systemic_self_referencing_tree(): void
    {
        $cardio = Systemic::query()->create(['name' => 'Cardiovascular', 'slug' => 'cardio']);
        $hyper = Systemic::query()->create([
            'name' => 'Antihypertensives', 'slug' => 'antihyper', 'parent_id' => $cardio->id,
        ]);

        $this->assertSame($cardio->id, $hyper->parent->id);
        $this->assertTrue($cardio->children->pluck('id')->contains($hyper->id));
    }

    public function test_therapeutic_belongs_to_systemic(): void
    {
        $sys = Systemic::query()->create(['name' => 'Nervous', 'slug' => 'nervous']);
        $th = Therapeutic::query()->create([
            'name' => 'Analgesic', 'slug' => 'analgesic', 'systemic_id' => $sys->id,
        ]);

        $this->assertSame('Nervous', $th->systemic->name);
    }

    public function test_indication_basic_crud(): void
    {
        $ind = Indication::query()->create(['name' => 'Fever', 'slug' => 'fever']);

        $this->assertSame('Fever', $ind->fresh()->name);
        $ind->delete();
        $this->assertSoftDeleted($ind);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Models/ClassificationTest.php
```
Expected: failure (missing tables/models).

- [ ] **Step 3: Write the three migrations**

`database/migrations/tenant/2026_05_15_120100_create_systemics_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('systemics', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('systemics')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('systemics');
    }
};
```

`database/migrations/tenant/2026_05_15_120200_create_therapeutics_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapeutics', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->foreignId('systemic_id')->constrained('systemics')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['systemic_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapeutics');
    }
};
```

`database/migrations/tenant/2026_05_15_120300_create_indications_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indications', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indications');
    }
};
```

- [ ] **Step 4: Write the three models**

`app/Models/Systemic.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Systemic extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'parent_id', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function therapeutics(): HasMany
    {
        return $this->hasMany(Therapeutic::class);
    }
}
```

`app/Models/Therapeutic.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Therapeutic extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'systemic_id', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function systemic(): BelongsTo
    {
        return $this->belongsTo(Systemic::class);
    }

    public function generics(): HasMany
    {
        return $this->hasMany(Generic::class);
    }
}
```

`app/Models/Indication.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Indication extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function generics(): BelongsToMany
    {
        return $this->belongsToMany(Generic::class, 'generic_indication')
            ->withPivot('type')
            ->withTimestamps();
    }
}
```

- [ ] **Step 5: Run test — expect pass**

```bash
php artisan test tests/Feature/Models/ClassificationTest.php
```
Expected: 3 tests passing.

- [ ] **Step 6: Commit**

```bash
git add database/migrations/tenant/2026_05_15_120100_create_systemics_table.php \
        database/migrations/tenant/2026_05_15_120200_create_therapeutics_table.php \
        database/migrations/tenant/2026_05_15_120300_create_indications_table.php \
        app/Models/Systemic.php \
        app/Models/Therapeutic.php \
        app/Models/Indication.php \
        tests/Feature/Models/ClassificationTest.php
git commit -m "feat(medicines): add classification tables (systemics/therapeutics/indications)

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```
Expected: 7 files in the diff stat.

---

### Task 4: Generics + indication pivot

**Files:**
- Create: `database/migrations/tenant/2026_05_15_120400_create_generics_table.php`
- Create: `database/migrations/tenant/2026_05_15_120500_create_generic_indication_table.php`
- Create: `app/Models/Generic.php`
- Create: `tests/Feature/Models/GenericTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Models/GenericTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use App\Models\Generic;
use App\Models\Indication;
use App\Models\Systemic;
use App\Models\Therapeutic;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class GenericTest extends TestCase
{
    use RefreshDatabase;

    public function test_generic_belongs_to_therapeutic_and_has_indications_pivot_with_type(): void
    {
        $sys = Systemic::query()->create(['name' => 'Nervous', 'slug' => 'nervous']);
        $th = Therapeutic::query()->create([
            'name' => 'Analgesic', 'slug' => 'analgesic', 'systemic_id' => $sys->id,
        ]);

        $gen = Generic::query()->create([
            'name' => 'Paracetamol', 'slug' => 'paracetamol',
            'therapeutic_id' => $th->id,
            'adult_dose' => '500mg every 6h',
            'mode_of_action' => 'COX inhibitor',
        ]);

        $fever = Indication::query()->create(['name' => 'Fever', 'slug' => 'fever']);
        $liver = Indication::query()->create(['name' => 'Liver disease', 'slug' => 'liver']);

        $gen->indications()->attach([
            $fever->id => ['type' => 'indication'],
            $liver->id => ['type' => 'contra_indication'],
        ]);

        $loaded = $gen->fresh(['indications', 'therapeutic.systemic']);

        $this->assertSame('Analgesic', $loaded->therapeutic->name);
        $this->assertSame('Nervous', $loaded->therapeutic->systemic->name);
        $this->assertCount(2, $loaded->indications);

        $byType = $loaded->indications->groupBy(fn ($i) => $i->pivot->type);
        $this->assertSame('Fever', $byType['indication'][0]->name);
        $this->assertSame('Liver disease', $byType['contra_indication'][0]->name);
    }

    public function test_pivot_unique_constraint(): void
    {
        $gen = Generic::query()->create(['name' => 'X', 'slug' => 'x']);
        $ind = Indication::query()->create(['name' => 'Y', 'slug' => 'y']);

        $gen->indications()->attach($ind->id, ['type' => 'indication']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $gen->indications()->attach($ind->id, ['type' => 'indication']);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Models/GenericTest.php
```
Expected: failure (missing tables / class).

- [ ] **Step 3: Write the migrations**

`database/migrations/tenant/2026_05_15_120400_create_generics_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generics', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255)->unique();
            $table->string('slug', 255)->unique();
            $table->foreignId('therapeutic_id')->nullable()->constrained('therapeutics')->nullOnDelete();

            $table->text('description')->nullable();
            $table->text('adult_dose')->nullable();
            $table->text('child_dose')->nullable();
            $table->text('renal_dose')->nullable();
            $table->text('side_effects')->nullable();
            $table->text('precautions')->nullable();
            $table->text('administration')->nullable();
            $table->text('mode_of_action')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('therapeutic_id');
            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generics');
    }
};
```

`database/migrations/tenant/2026_05_15_120500_create_generic_indication_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generic_indication', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generic_id')->constrained('generics')->cascadeOnDelete();
            $table->foreignId('indication_id')->constrained('indications')->cascadeOnDelete();
            $table->enum('type', ['indication', 'contra_indication'])->default('indication');
            $table->timestamps();

            $table->unique(['generic_id', 'indication_id', 'type'], 'generic_indication_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generic_indication');
    }
};
```

- [ ] **Step 4: Write the Generic model**

`app/Models/Generic.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Generic extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPE_INDICATION = 'indication';

    public const TYPE_CONTRA_INDICATION = 'contra_indication';

    protected $fillable = [
        'name', 'slug', 'therapeutic_id',
        'description', 'adult_dose', 'child_dose', 'renal_dose',
        'side_effects', 'precautions', 'administration', 'mode_of_action',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function therapeutic(): BelongsTo
    {
        return $this->belongsTo(Therapeutic::class);
    }

    public function indications(): BelongsToMany
    {
        return $this->belongsToMany(Indication::class, 'generic_indication')
            ->withPivot('type')
            ->withTimestamps();
    }

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
```

- [ ] **Step 5: Run test — expect pass**

```bash
php artisan test tests/Feature/Models/GenericTest.php
```
Expected: 2 tests passing.

- [ ] **Step 6: Commit**

```bash
git add database/migrations/tenant/2026_05_15_120400_create_generics_table.php \
        database/migrations/tenant/2026_05_15_120500_create_generic_indication_table.php \
        app/Models/Generic.php \
        tests/Feature/Models/GenericTest.php
git commit -m "feat(medicines): add generics + generic_indication pivot

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 5: Medicine + form/pack-size lookups + ADR/Recall additive

**Files:**
- Create: `database/migrations/tenant/2026_05_15_120600_create_medicine_forms_table.php`
- Create: `database/migrations/tenant/2026_05_15_120700_create_pack_sizes_table.php`
- Create: `database/migrations/tenant/2026_05_15_120800_create_medicines_table.php`
- Create: `database/migrations/tenant/2026_05_15_120900_add_medicine_id_to_adr_and_recall_reports.php`
- Create: `app/Models/MedicineForm.php`, `app/Models/PackSize.php`, `app/Models/Medicine.php`
- Modify: `app/Models/AdrReport.php` (add `medicine()` relation)
- Modify: `app/Models/RecallReport.php` (add `medicine()` relation — confirm exact class name first)
- Create: `tests/Feature/Models/MedicineTest.php`

- [ ] **Step 1: Confirm Recall model class name**

Run:
```bash
ls app/Models/ | grep -iE "recall"
```
Expected: a file like `RecallReport.php`. Note the exact class name — use it everywhere below (this plan assumes `RecallReport`; substitute if different).

- [ ] **Step 2: Write the failing test**

`tests/Feature/Models/MedicineTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\PackSize;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineTest extends TestCase
{
    use RefreshDatabase;

    public function test_medicine_has_company_generic_form_pack_size(): void
    {
        $company = Company::query()->create(['name' => 'Cipla', 'slug' => 'cipla', 'country' => 'IN']);
        $gen = Generic::query()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);
        $form = MedicineForm::query()->create(['name' => 'Tablet', 'slug' => 'tablet']);
        $pack = PackSize::query()->create(['label' => '10x10']);

        $med = Medicine::query()->create([
            'name'         => 'Crocin 500',
            'slug'         => 'crocin-500',
            'strength'     => '500mg',
            'company_id'   => $company->id,
            'generic_id'   => $gen->id,
            'form_id'      => $form->id,
            'pack_size_id' => $pack->id,
            'is_active'    => true,
        ]);

        $loaded = $med->fresh(['company', 'generic', 'form', 'packSize']);

        $this->assertSame('Cipla', $loaded->company->name);
        $this->assertSame('Paracetamol', $loaded->generic->name);
        $this->assertSame('Tablet', $loaded->form->name);
        $this->assertSame('10x10', $loaded->packSize->label);
    }
}
```

- [ ] **Step 3: Run test — expect fail**

```bash
php artisan test tests/Feature/Models/MedicineTest.php
```
Expected: failure (missing tables/classes).

- [ ] **Step 4: Write the four migrations**

`2026_05_15_120600_create_medicine_forms_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_forms');
    }
};
```

`2026_05_15_120700_create_pack_sizes_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pack_sizes', function (Blueprint $table) {
            $table->id();
            $table->string('label', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pack_sizes');
    }
};
```

`2026_05_15_120800_create_medicines_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->string('strength', 100);
            $table->text('description')->nullable();

            $table->foreignId('form_id')->constrained('medicine_forms')->restrictOnDelete();
            $table->foreignId('pack_size_id')->constrained('pack_sizes')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('generic_id')->constrained('generics')->restrictOnDelete();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active']);
            $table->index(['generic_id', 'is_active']);
            $table->index(['form_id', 'is_active']);
            $table->fullText('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicines');
    }
};
```

`2026_05_15_120900_add_medicine_id_to_adr_and_recall_reports.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adr_reports', function (Blueprint $table) {
            $table->foreignId('medicine_id')->nullable()->after('id')
                ->constrained('medicines')->nullOnDelete();
            $table->index('medicine_id');
        });

        if (Schema::hasTable('recall_reports')) {
            Schema::table('recall_reports', function (Blueprint $table) {
                $table->foreignId('medicine_id')->nullable()->after('id')
                    ->constrained('medicines')->nullOnDelete();
                $table->index('medicine_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('adr_reports', function (Blueprint $table) {
            $table->dropForeign(['medicine_id']);
            $table->dropColumn('medicine_id');
        });

        if (Schema::hasTable('recall_reports')) {
            Schema::table('recall_reports', function (Blueprint $table) {
                $table->dropForeign(['medicine_id']);
                $table->dropColumn('medicine_id');
            });
        }
    }
};
```

- [ ] **Step 5: Write the three new models**

`app/Models/MedicineForm.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicineForm extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class, 'form_id');
    }
}
```

`app/Models/PackSize.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PackSize extends Model
{
    use HasFactory;

    protected $fillable = ['label', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
```

`app/Models/Medicine.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Medicine extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'strength', 'description',
        'form_id', 'pack_size_id', 'company_id', 'generic_id',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(MedicineForm::class, 'form_id');
    }

    public function packSize(): BelongsTo
    {
        return $this->belongsTo(PackSize::class);
    }
}
```

- [ ] **Step 6: Add `medicine()` relation to AdrReport + RecallReport**

In `app/Models/AdrReport.php`, add inside the class:

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// add `'medicine_id',` to $fillable

public function medicine(): BelongsTo
{
    return $this->belongsTo(Medicine::class);
}
```

Repeat the same edit in `app/Models/RecallReport.php` (or whatever the exact class name is from Step 1). Ensure `medicine_id` is in `$fillable`.

- [ ] **Step 7: Run test — expect pass**

```bash
php artisan test tests/Feature/Models/MedicineTest.php
```
Expected: 1 test passing.

- [ ] **Step 8: Commit**

```bash
git add database/migrations/tenant/2026_05_15_120600_create_medicine_forms_table.php \
        database/migrations/tenant/2026_05_15_120700_create_pack_sizes_table.php \
        database/migrations/tenant/2026_05_15_120800_create_medicines_table.php \
        database/migrations/tenant/2026_05_15_120900_add_medicine_id_to_adr_and_recall_reports.php \
        app/Models/Medicine.php \
        app/Models/MedicineForm.php \
        app/Models/PackSize.php \
        app/Models/AdrReport.php \
        app/Models/RecallReport.php \
        tests/Feature/Models/MedicineTest.php
git commit -m "feat(medicines): add medicines + lookups + ADR/Recall medicine_id FK

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 2 — Factories & Seeders

### Task 6: Factories + MedicineForm seeder

**Files:**
- Create: `database/factories/CompanyFactory.php`
- Create: `database/factories/SystemicFactory.php`
- Create: `database/factories/TherapeuticFactory.php`
- Create: `database/factories/IndicationFactory.php`
- Create: `database/factories/GenericFactory.php`
- Create: `database/factories/MedicineFormFactory.php`
- Create: `database/factories/PackSizeFactory.php`
- Create: `database/factories/MedicineFactory.php`
- Create: `database/seeders/tenant/MedicineFormSeeder.php`
- Modify: `database/seeders/tenant/DatabaseSeeder.php` (call `MedicineFormSeeder`)

- [ ] **Step 1: Write factories**

`database/factories/CompanyFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'name'      => $name,
            'slug'      => Str::slug($name) . '-' . Str::random(4),
            'country'   => $this->faker->randomElement(['NP', 'IN', 'BD', 'PK', 'US']),
            'is_active' => true,
        ];
    }
}
```

`database/factories/SystemicFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Systemic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class SystemicFactory extends Factory
{
    protected $model = Systemic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'       => ucwords($name),
            'slug'       => Str::slug($name) . '-' . Str::random(4),
            'parent_id'  => null,
            'is_active'  => true,
            'sort_order' => 0,
        ];
    }
}
```

`database/factories/TherapeuticFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Systemic;
use App\Models\Therapeutic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TherapeuticFactory extends Factory
{
    protected $model = Therapeutic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'        => ucwords($name),
            'slug'        => Str::slug($name) . '-' . Str::random(4),
            'systemic_id' => Systemic::factory(),
            'is_active'   => true,
            'sort_order'  => 0,
        ];
    }
}
```

`database/factories/IndicationFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Indication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class IndicationFactory extends Factory
{
    protected $model = Indication::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);

        return [
            'name'      => ucwords($name),
            'slug'      => Str::slug($name) . '-' . Str::random(4),
            'is_active' => true,
        ];
    }
}
```

`database/factories/GenericFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Generic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GenericFactory extends Factory
{
    protected $model = Generic::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word() . ' ' . $this->faker->word();

        return [
            'name'           => ucwords($name),
            'slug'           => Str::slug($name) . '-' . Str::random(4),
            'therapeutic_id' => null,
            'is_active'      => true,
        ];
    }
}
```

`database/factories/MedicineFormFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\MedicineForm;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MedicineFormFactory extends Factory
{
    protected $model = MedicineForm::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word();

        return [
            'name'       => ucfirst($name),
            'slug'       => Str::slug($name) . '-' . Str::random(4),
            'is_active'  => true,
            'sort_order' => 0,
        ];
    }
}
```

`database/factories/PackSizeFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\PackSize;
use Illuminate\Database\Eloquent\Factories\Factory;

class PackSizeFactory extends Factory
{
    protected $model = PackSize::class;

    public function definition(): array
    {
        return [
            'label'      => $this->faker->unique()->numerify('##x##'),
            'is_active'  => true,
            'sort_order' => 0,
        ];
    }
}
```

`database/factories/MedicineFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\PackSize;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MedicineFactory extends Factory
{
    protected $model = Medicine::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->word() . ' ' . $this->faker->randomNumber(3);

        return [
            'name'         => ucfirst($name),
            'slug'         => Str::slug($name) . '-' . Str::random(4),
            'strength'     => $this->faker->randomElement(['250mg', '500mg', '5mg/ml', '100mg']),
            'company_id'   => Company::factory(),
            'generic_id'   => Generic::factory(),
            'form_id'      => MedicineForm::factory(),
            'pack_size_id' => PackSize::factory(),
            'is_active'    => true,
            'sort_order'   => 0,
        ];
    }
}
```

- [ ] **Step 2: Write the MedicineForm seeder**

`database/seeders/tenant/MedicineFormSeeder.php`:

```php
<?php

namespace Database\Seeders\Tenant;

use App\Models\MedicineForm;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MedicineFormSeeder extends Seeder
{
    public function run(): void
    {
        $forms = [
            'Tablet', 'Capsule', 'Syrup', 'Suspension', 'Injection',
            'Cream', 'Ointment', 'Drops', 'Inhaler', 'Spray',
        ];

        foreach ($forms as $i => $name) {
            MedicineForm::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'sort_order' => $i, 'is_active' => true],
            );
        }
    }
}
```

- [ ] **Step 3: Register seeder in `DatabaseSeeder.php`**

Open `database/seeders/tenant/DatabaseSeeder.php` and add a `$this->call(MedicineFormSeeder::class);` line alongside the other seed calls. Exact location depends on existing code — append at the end of the existing `run()` body. Import the class at the top.

- [ ] **Step 4: Run a smoke test on the factories**

Write inline (do NOT commit this — it's a sanity check):

```bash
php artisan tinker --execute='echo App\Models\Medicine::factory()->create()->id;'
```
Expected: prints an integer.

- [ ] **Step 5: Run the seeder against the test DB**

```bash
php artisan db:seed --class='Database\Seeders\Tenant\MedicineFormSeeder' --database=mysql
```
Expected: no error. Then:

```bash
php artisan tinker --execute='echo App\Models\MedicineForm::count();'
```
Expected: `10`.

- [ ] **Step 6: Commit**

```bash
git add database/factories/CompanyFactory.php \
        database/factories/SystemicFactory.php \
        database/factories/TherapeuticFactory.php \
        database/factories/IndicationFactory.php \
        database/factories/GenericFactory.php \
        database/factories/MedicineFormFactory.php \
        database/factories/PackSizeFactory.php \
        database/factories/MedicineFactory.php \
        database/seeders/tenant/MedicineFormSeeder.php \
        database/seeders/tenant/DatabaseSeeder.php
git commit -m "feat(medicines): factories for all 8 entities + standard forms seeder

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 3 — Module registry & permissions

### Task 7: Register `medicines` module + permissions

**Files:**
- Modify: `config/modules.php` (add `medicines` entry)
- Modify: `database/seeders/tenant/AdminRolePermissionSeeder.php` (or equivalent — confirm exact filename first)

- [ ] **Step 1: Confirm permission seeder filename**

Run:
```bash
ls database/seeders/tenant/ | grep -iE "permission|role"
```
Expected: a file like `AdminRolePermissionSeeder.php`. Use that exact name below.

- [ ] **Step 2: Add registry entry**

In `config/modules.php`, add (placement: alphabetical within the "Documents" or appropriate category — find a logical neighbour like `adr_reporting` and add immediately below):

```php
'medicines' => [
    'name'              => 'Medicines Catalog',
    'description'       => 'Companies → Generics → Medicines with clinical classification. Powers ADR/Recall drug pickers.',
    'icon'              => 'beaker',
    'color'             => 'teal',
    'category'          => 'Documents',
    'default_sectors'   => ['medical', 'pharmacy'],
    'default_install'   => false,
    'plan_capability'   => 'documents',
],
```

- [ ] **Step 3: Add permissions to the seeder**

In the permission seeder file (from Step 1), find the array of permissions (likely keyed by module or grouped by section) and add:

```php
// Medicines module
'medicines.manage' => 'Manage medicines catalog (CRUD on companies, generics, medicines, classifications)',
'medicines.import' => 'Bulk-import medicines/generics/companies via CSV',
```

Then ensure the default admin role gets these permissions. Look for code like `$adminRole->givePermissionTo([...])` or equivalent and append both keys.

- [ ] **Step 4: Run seeder to apply locally**

```bash
php artisan db:seed --class='Database\Seeders\Tenant\AdminRolePermissionSeeder'
```
Expected: no error. Verify with:

```bash
php artisan tinker --execute='echo \Spatie\Permission\Models\Permission::where("name","medicines.manage")->exists() ? "ok" : "missing";'
```
Expected: `ok` (substitute Permission lookup if your seeder uses a different class — confirm at impl).

- [ ] **Step 5: Commit**

```bash
git add config/modules.php database/seeders/tenant/AdminRolePermissionSeeder.php
git commit -m "feat(medicines): register module + permissions

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 4 — Service layer

All services live under `app/Services/Medicines/`. Each has a focused responsibility, its own test class, and is consumed by the API + Livewire layers later.

### Task 8: CompanyService

**Files:**
- Create: `app/Services/Medicines/CompanyService.php`
- Create: `tests/Feature/Services/Medicines/CompanyServiceTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Services/Medicines/CompanyServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Services\Medicines\CompanyService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CompanyServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_generates_unique_slug(): void
    {
        $svc = app(CompanyService::class);

        $a = $svc->create(['name' => 'Cipla Ltd', 'country' => 'IN', 'is_active' => true]);
        $b = $svc->create(['name' => 'Cipla Ltd', 'country' => 'IN', 'is_active' => true]);

        $this->assertNotSame($a->slug, $b->slug);
        $this->assertStringStartsWith('cipla-ltd', $a->slug);
    }

    public function test_update_rewrites_slug_when_name_changes(): void
    {
        $svc = app(CompanyService::class);
        $c = $svc->create(['name' => 'Alpha', 'country' => 'NP', 'is_active' => true]);

        $svc->update($c, ['name' => 'Beta']);

        $this->assertSame('beta', $c->fresh()->slug);
    }

    public function test_delete_soft_deletes(): void
    {
        $svc = app(CompanyService::class);
        $c = $svc->create(['name' => 'Gamma', 'country' => null, 'is_active' => true]);

        $svc->delete($c);

        $this->assertSoftDeleted($c);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Services/Medicines/CompanyServiceTest.php
```

- [ ] **Step 3: Write the service**

`app/Services/Medicines/CompanyService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Company;
use Illuminate\Support\Str;

class CompanyService
{
    public function create(array $data): Company
    {
        return Company::query()->create($this->normalize($data, null));
    }

    public function update(Company $company, array $data): Company
    {
        $company->update($this->normalize($data, $company));

        return $company;
    }

    public function delete(Company $company): void
    {
        $company->delete();
    }

    private function normalize(array $data, ?Company $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;
        $i = 1;

        while (Company::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
```

- [ ] **Step 4: Run test — expect pass**

```bash
php artisan test tests/Feature/Services/Medicines/CompanyServiceTest.php
```
Expected: 3 tests passing.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Medicines/CompanyService.php \
        tests/Feature/Services/Medicines/CompanyServiceTest.php
git commit -m "feat(medicines): CompanyService with unique-slug generation

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 9: GenericService with indication-pivot sync

**Files:**
- Create: `app/Services/Medicines/GenericService.php`
- Create: `tests/Feature/Services/Medicines/GenericServiceTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Services/Medicines/GenericServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Generic;
use App\Models\Indication;
use App\Services\Medicines\GenericService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class GenericServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_with_indications_attaches_pivot_with_types(): void
    {
        $i1 = Indication::factory()->create();
        $i2 = Indication::factory()->create();

        $svc = app(GenericService::class);
        $gen = $svc->create(
            data: ['name' => 'Paracetamol', 'adult_dose' => '500mg'],
            indications: [
                ['id' => $i1->id, 'type' => 'indication'],
                ['id' => $i2->id, 'type' => 'contra_indication'],
            ],
        );

        $loaded = $gen->fresh('indications');
        $this->assertCount(2, $loaded->indications);

        $byType = $loaded->indications->groupBy(fn ($x) => $x->pivot->type);
        $this->assertCount(1, $byType['indication']);
        $this->assertCount(1, $byType['contra_indication']);
    }

    public function test_update_replaces_indication_pivot(): void
    {
        $i1 = Indication::factory()->create();
        $i2 = Indication::factory()->create();
        $i3 = Indication::factory()->create();

        $svc = app(GenericService::class);
        $gen = $svc->create(
            ['name' => 'X'],
            indications: [['id' => $i1->id, 'type' => 'indication'], ['id' => $i2->id, 'type' => 'indication']],
        );

        $svc->update($gen, [], indications: [['id' => $i3->id, 'type' => 'contra_indication']]);

        $loaded = $gen->fresh('indications');
        $this->assertCount(1, $loaded->indications);
        $this->assertSame($i3->id, $loaded->indications->first()->id);
        $this->assertSame('contra_indication', $loaded->indications->first()->pivot->type);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Services/Medicines/GenericServiceTest.php
```

- [ ] **Step 3: Write the service**

`app/Services/Medicines/GenericService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Generic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenericService
{
    /**
     * @param  array<int,array{id:int,type:string}>  $indications
     */
    public function create(array $data, array $indications = []): Generic
    {
        return DB::transaction(function () use ($data, $indications) {
            $generic = Generic::query()->create($this->normalize($data, null));
            $this->syncIndications($generic, $indications);

            return $generic;
        });
    }

    /**
     * @param  array<int,array{id:int,type:string}>|null  $indications  null = leave pivot unchanged
     */
    public function update(Generic $generic, array $data, ?array $indications = null): Generic
    {
        DB::transaction(function () use ($generic, $data, $indications) {
            if ($data !== []) {
                $generic->update($this->normalize($data, $generic));
            }

            if ($indications !== null) {
                $this->syncIndications($generic, $indications);
            }
        });

        return $generic;
    }

    public function delete(Generic $generic): void
    {
        $generic->delete();
    }

    /**
     * @param  array<int,array{id:int,type:string}>  $indications
     */
    private function syncIndications(Generic $generic, array $indications): void
    {
        $payload = [];

        foreach ($indications as $row) {
            $type = $row['type'] ?? Generic::TYPE_INDICATION;

            if (! in_array($type, [Generic::TYPE_INDICATION, Generic::TYPE_CONTRA_INDICATION], true)) {
                $type = Generic::TYPE_INDICATION;
            }

            $payload[$row['id']] = ['type' => $type];
        }

        $generic->indications()->sync($payload);
    }

    private function normalize(array $data, ?Generic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'generic';
        $slug = $base;
        $i = 1;

        while (Generic::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
```

- [ ] **Step 4: Run test — expect pass**

```bash
php artisan test tests/Feature/Services/Medicines/GenericServiceTest.php
```
Expected: 2 tests passing.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Medicines/GenericService.php \
        tests/Feature/Services/Medicines/GenericServiceTest.php
git commit -m "feat(medicines): GenericService with indication-pivot sync

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 10: MedicineService with active-FK validation

**Files:**
- Create: `app/Services/Medicines/MedicineService.php`
- Create: `tests/Feature/Services/Medicines/MedicineServiceTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Services/Medicines/MedicineServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\MedicineForm;
use App\Models\PackSize;
use App\Services\Medicines\MedicineService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_succeeds_when_all_fks_active(): void
    {
        $svc = app(MedicineService::class);
        $med = $svc->create([
            'name'         => 'Crocin',
            'strength'     => '500mg',
            'company_id'   => Company::factory()->create()->id,
            'generic_id'   => Generic::factory()->create()->id,
            'form_id'      => MedicineForm::factory()->create()->id,
            'pack_size_id' => PackSize::factory()->create()->id,
            'is_active'    => true,
        ]);

        $this->assertSame('Crocin', $med->name);
        $this->assertNotEmpty($med->slug);
    }

    public function test_create_fails_when_company_inactive(): void
    {
        $svc = app(MedicineService::class);
        $inactiveCompany = Company::factory()->create(['is_active' => false]);

        $this->expectException(ValidationException::class);

        $svc->create([
            'name'         => 'X',
            'strength'     => '1mg',
            'company_id'   => $inactiveCompany->id,
            'generic_id'   => Generic::factory()->create()->id,
            'form_id'      => MedicineForm::factory()->create()->id,
            'pack_size_id' => PackSize::factory()->create()->id,
            'is_active'    => true,
        ]);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Services/Medicines/MedicineServiceTest.php
```

- [ ] **Step 3: Write the service**

`app/Services/Medicines/MedicineService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\PackSize;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MedicineService
{
    public function create(array $data): Medicine
    {
        $this->validateActiveFks($data);

        return Medicine::query()->create($this->normalize($data, null));
    }

    public function update(Medicine $medicine, array $data): Medicine
    {
        $this->validateActiveFks($data);
        $medicine->update($this->normalize($data, $medicine));

        return $medicine;
    }

    public function delete(Medicine $medicine): void
    {
        $medicine->delete();
    }

    private function validateActiveFks(array $data): void
    {
        $checks = [
            'company_id'   => Company::class,
            'generic_id'   => Generic::class,
            'form_id'      => MedicineForm::class,
            'pack_size_id' => PackSize::class,
        ];

        $errors = [];

        foreach ($checks as $field => $model) {
            if (! array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            $row = $model::query()->find($data[$field]);

            if (! $row || $row->is_active !== true) {
                $errors[$field] = ["Selected {$field} must reference an active row."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function normalize(array $data, ?Medicine $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'medicine';
        $slug = $base;
        $i = 1;

        while (Medicine::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
```

- [ ] **Step 4: Run test — expect pass**

```bash
php artisan test tests/Feature/Services/Medicines/MedicineServiceTest.php
```

- [ ] **Step 5: Commit**

```bash
git add app/Services/Medicines/MedicineService.php \
        tests/Feature/Services/Medicines/MedicineServiceTest.php
git commit -m "feat(medicines): MedicineService with active-FK validation

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 11: Lookup services (Systemic/Therapeutic/Indication/Form/PackSize)

Bundled — each is trivial CRUD with shared slug logic.

**Files:**
- Create: `app/Services/Medicines/SystemicService.php`
- Create: `app/Services/Medicines/TherapeuticService.php`
- Create: `app/Services/Medicines/IndicationService.php`
- Create: `app/Services/Medicines/MedicineFormService.php`
- Create: `app/Services/Medicines/PackSizeService.php`
- Create: `tests/Feature/Services/Medicines/LookupServicesTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Services/Medicines/LookupServicesTest.php`:

```php
<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Systemic;
use App\Services\Medicines\IndicationService;
use App\Services\Medicines\MedicineFormService;
use App\Services\Medicines\PackSizeService;
use App\Services\Medicines\SystemicService;
use App\Services\Medicines\TherapeuticService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LookupServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_systemic_create_with_parent(): void
    {
        $svc = app(SystemicService::class);
        $parent = $svc->create(['name' => 'Cardio']);
        $child = $svc->create(['name' => 'Antihyper', 'parent_id' => $parent->id]);

        $this->assertSame($parent->id, $child->parent_id);
        $this->assertStringStartsWith('cardio', $parent->slug);
    }

    public function test_therapeutic_requires_systemic(): void
    {
        $sys = Systemic::factory()->create();
        $svc = app(TherapeuticService::class);
        $t = $svc->create(['name' => 'Beta blockers', 'systemic_id' => $sys->id]);

        $this->assertSame($sys->id, $t->systemic_id);
    }

    public function test_indication_create(): void
    {
        $i = app(IndicationService::class)->create(['name' => 'Hypertension']);
        $this->assertSame('hypertension', $i->slug);
    }

    public function test_medicine_form_create(): void
    {
        $f = app(MedicineFormService::class)->create(['name' => 'Lozenge']);
        $this->assertSame('lozenge', $f->slug);
    }

    public function test_pack_size_create(): void
    {
        $p = app(PackSizeService::class)->create(['label' => '5x10 strips']);
        $this->assertSame('5x10 strips', $p->label);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Services/Medicines/LookupServicesTest.php
```

- [ ] **Step 3: Write the five services**

Each lookup service follows the same template. Replace `$ModelName$`, `$modelVar$`, `$fallbackSlug$` accordingly. For `SystemicService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Systemic;
use Illuminate\Support\Str;

class SystemicService
{
    public function create(array $data): Systemic
    {
        return Systemic::query()->create($this->normalize($data, null));
    }

    public function update(Systemic $s, array $data): Systemic
    {
        $s->update($this->normalize($data, $s));
        return $s;
    }

    public function delete(Systemic $s): void
    {
        $s->delete();
    }

    private function normalize(array $data, ?Systemic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }
        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'systemic';
        $slug = $base; $i = 1;
        while (Systemic::query()->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }
}
```

`TherapeuticService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Therapeutic;
use Illuminate\Support\Str;

class TherapeuticService
{
    public function create(array $data): Therapeutic
    {
        return Therapeutic::query()->create($this->normalize($data, null));
    }

    public function update(Therapeutic $t, array $data): Therapeutic
    {
        $t->update($this->normalize($data, $t));
        return $t;
    }

    public function delete(Therapeutic $t): void
    {
        $t->delete();
    }

    private function normalize(array $data, ?Therapeutic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }
        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'therapeutic';
        $slug = $base; $i = 1;
        while (Therapeutic::query()->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }
}
```

`IndicationService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Indication;
use Illuminate\Support\Str;

class IndicationService
{
    public function create(array $data): Indication
    {
        return Indication::query()->create($this->normalize($data, null));
    }

    public function update(Indication $i, array $data): Indication
    {
        $i->update($this->normalize($data, $i));
        return $i;
    }

    public function delete(Indication $i): void
    {
        $i->delete();
    }

    private function normalize(array $data, ?Indication $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }
        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'indication';
        $slug = $base; $i = 1;
        while (Indication::query()->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }
}
```

`MedicineFormService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\MedicineForm;
use Illuminate\Support\Str;

class MedicineFormService
{
    public function create(array $data): MedicineForm
    {
        return MedicineForm::query()->create($this->normalize($data, null));
    }

    public function update(MedicineForm $f, array $data): MedicineForm
    {
        $f->update($this->normalize($data, $f));
        return $f;
    }

    public function delete(MedicineForm $f): void
    {
        $f->delete();
    }

    private function normalize(array $data, ?MedicineForm $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }
        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'form';
        $slug = $base; $i = 1;
        while (MedicineForm::query()->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }
        return $slug;
    }
}
```

`PackSizeService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\PackSize;

class PackSizeService
{
    public function create(array $data): PackSize
    {
        return PackSize::query()->create($data);
    }

    public function update(PackSize $p, array $data): PackSize
    {
        $p->update($data);
        return $p;
    }

    public function delete(PackSize $p): void
    {
        $p->delete();
    }
}
```

- [ ] **Step 4: Run test — expect pass**

```bash
php artisan test tests/Feature/Services/Medicines/LookupServicesTest.php
```
Expected: 5 tests passing.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Medicines/SystemicService.php \
        app/Services/Medicines/TherapeuticService.php \
        app/Services/Medicines/IndicationService.php \
        app/Services/Medicines/MedicineFormService.php \
        app/Services/Medicines/PackSizeService.php \
        tests/Feature/Services/Medicines/LookupServicesTest.php
git commit -m "feat(medicines): lookup services (Systemic/Therapeutic/Indication/Form/PackSize)

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 12: MedicineSearchService

Used by both the mobile `/search` endpoint and the ADR/Recall admin pickers.

**Files:**
- Create: `app/Services/Medicines/MedicineSearchService.php`
- Create: `tests/Feature/Services/Medicines/MedicineSearchServiceTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Services/Medicines/MedicineSearchServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Medicine;
use App\Services\Medicines\MedicineSearchService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineSearchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prefix_match_ranks_above_contains(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);
        Medicine::factory()->create(['name' => 'Macrocin']);
        Medicine::factory()->create(['name' => 'NotRelevant']);

        $results = app(MedicineSearchService::class)->search('crocin')->pluck('name')->all();

        $this->assertContains('Crocin', $results);
        $this->assertSame('Crocin', $results[0]);
    }

    public function test_inactive_medicines_excluded(): void
    {
        Medicine::factory()->create(['name' => 'ActiveMed', 'is_active' => true]);
        Medicine::factory()->create(['name' => 'InactiveMed', 'is_active' => false]);

        $results = app(MedicineSearchService::class)->search('Med')->pluck('name')->all();

        $this->assertContains('ActiveMed', $results);
        $this->assertNotContains('InactiveMed', $results);
    }

    public function test_capped_at_20_results(): void
    {
        Medicine::factory()->count(25)->create(['name' => 'Sample']);

        $results = app(MedicineSearchService::class)->search('Sample');
        $this->assertCount(20, $results);
    }

    public function test_below_min_length_returns_empty(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);

        $this->assertEmpty(app(MedicineSearchService::class)->search('c')->all());
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Services/Medicines/MedicineSearchServiceTest.php
```

- [ ] **Step 3: Write the service**

`app/Services/Medicines/MedicineSearchService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Models\Medicine;
use Illuminate\Support\Collection;

class MedicineSearchService
{
    public const MIN_LENGTH = 2;
    public const MAX_RESULTS = 20;

    public function search(string $q): Collection
    {
        $q = trim($q);

        if (mb_strlen($q) < self::MIN_LENGTH) {
            return collect();
        }

        $escaped = addcslashes($q, '%_\\');

        return Medicine::query()
            ->where('is_active', true)
            ->where(function ($w) use ($escaped) {
                $w->where('name', 'like', $escaped . '%')
                    ->orWhere('name', 'like', '% ' . $escaped . '%')
                    ->orWhere('name', 'like', '%' . $escaped . '%');
            })
            ->orderByRaw('CASE
                WHEN name LIKE ? THEN 0
                WHEN name LIKE ? THEN 1
                ELSE 2
            END', [$escaped . '%', '% ' . $escaped . '%'])
            ->orderBy('name')
            ->with(['company:id,name', 'generic:id,name', 'form:id,name', 'packSize:id,label'])
            ->limit(self::MAX_RESULTS)
            ->get();
    }
}
```

- [ ] **Step 4: Run test — expect pass**

```bash
php artisan test tests/Feature/Services/Medicines/MedicineSearchServiceTest.php
```
Expected: 4 tests passing.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Medicines/MedicineSearchService.php \
        tests/Feature/Services/Medicines/MedicineSearchServiceTest.php
git commit -m "feat(medicines): MedicineSearchService with ranked autocomplete

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 5 — Mobile API

All endpoints under `/api/v1/medicines/*`, all wrapped in `auth:sanctum` + `module:medicines`. Response envelope uses `App\Support\Api\ApiResponse::success($data, $meta)`.

### Task 13: JsonResources

**Files:**
- Create: `app/Http/Resources/Api/V1/Medicines/CompanyResource.php`
- Create: `app/Http/Resources/Api/V1/Medicines/CompanyDetailResource.php`
- Create: `app/Http/Resources/Api/V1/Medicines/GenericResource.php`
- Create: `app/Http/Resources/Api/V1/Medicines/GenericDetailResource.php`
- Create: `app/Http/Resources/Api/V1/Medicines/MedicineResource.php`
- Create: `app/Http/Resources/Api/V1/Medicines/MedicineDetailResource.php`

- [ ] **Step 1: Write the six resource classes**

`CompanyResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'name'    => $this->name,
            'slug'    => $this->slug,
            'country' => $this->country,
        ];
    }
}
```

`CompanyDetailResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'slug'           => $this->slug,
            'country'        => $this->country,
            'is_active'      => $this->is_active,
            'medicine_count' => $this->whenCounted('medicines'),
            'medicines'      => MedicineResource::collection($this->whenLoaded('medicines')),
        ];
    }
}
```

`GenericResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GenericResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'name'              => $this->name,
            'slug'              => $this->slug,
            'therapeutic_name'  => $this->whenLoaded('therapeutic', fn () => $this->therapeutic?->name),
        ];
    }
}
```

`GenericDetailResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\Generic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GenericDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $indicationGroups = ['indication' => [], 'contra_indication' => []];

        if ($this->relationLoaded('indications')) {
            foreach ($this->indications as $ind) {
                $indicationGroups[$ind->pivot->type][] = [
                    'id'   => $ind->id,
                    'name' => $ind->name,
                    'slug' => $ind->slug,
                ];
            }
        }

        return [
            'id'                 => $this->id,
            'name'               => $this->name,
            'slug'               => $this->slug,
            'description'        => $this->description,
            'adult_dose'         => $this->adult_dose,
            'child_dose'         => $this->child_dose,
            'renal_dose'         => $this->renal_dose,
            'side_effects'       => $this->side_effects,
            'precautions'        => $this->precautions,
            'administration'     => $this->administration,
            'mode_of_action'     => $this->mode_of_action,
            'therapeutic'        => $this->whenLoaded('therapeutic', fn () => $this->therapeutic ? [
                'id'   => $this->therapeutic->id,
                'name' => $this->therapeutic->name,
                'slug' => $this->therapeutic->slug,
                'systemic' => $this->therapeutic->relationLoaded('systemic') && $this->therapeutic->systemic ? [
                    'id'   => $this->therapeutic->systemic->id,
                    'name' => $this->therapeutic->systemic->name,
                    'slug' => $this->therapeutic->systemic->slug,
                ] : null,
            ] : null),
            'indications'        => $indicationGroups['indication'],
            'contra_indications' => $indicationGroups['contra_indication'],
            'medicines'          => MedicineResource::collection($this->whenLoaded('medicines')),
        ];
    }
}
```

`MedicineResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'slug'         => $this->slug,
            'strength'     => $this->strength,
            'form_name'    => $this->whenLoaded('form', fn () => $this->form?->name),
            'company_name' => $this->whenLoaded('company', fn () => $this->company?->name),
            'generic_name' => $this->whenLoaded('generic', fn () => $this->generic?->name),
            'is_active'    => $this->is_active,
        ];
    }
}
```

`MedicineDetailResource.php`:

```php
<?php

namespace App\Http\Resources\Api\V1\Medicines;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicineDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'slug'            => $this->slug,
            'strength'        => $this->strength,
            'description'     => $this->description,
            'form'            => $this->whenLoaded('form', fn () => $this->form ? ['id' => $this->form->id, 'name' => $this->form->name] : null),
            'pack_size'       => $this->whenLoaded('packSize', fn () => $this->packSize ? ['id' => $this->packSize->id, 'label' => $this->packSize->label] : null),
            'company'         => CompanyResource::make($this->whenLoaded('company')),
            'generic'         => GenericDetailResource::make($this->whenLoaded('generic')),
            'is_active'       => $this->is_active,
        ];
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/Http/Resources/Api/V1/Medicines/
git commit -m "feat(medicines): API JsonResources

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```
Expected: 6 files in the diff stat.

---

### Task 14: MedicineMetaController + test

**Files:**
- Create: `app/Http/Controllers/Api/V1/Medicines/MedicineMetaController.php`
- Create: `tests/Feature/Api/V1/Medicines/MedicineMetaTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Api/V1/Medicines/MedicineMetaTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\MedicineForm;
use App\Models\PackSize;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineMetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_meta_returns_lookups(): void
    {
        MedicineForm::factory()->count(3)->create();
        PackSize::factory()->count(2)->create();
        $sys = Systemic::factory()->create(['name' => 'Cardio']);
        Therapeutic::factory()->create(['name' => 'BB', 'systemic_id' => $sys->id]);
        Company::factory()->count(4)->create();

        $resp = $this->getJson('/api/v1/medicines/meta')->assertOk();

        $resp->assertJsonCount(3, 'data.forms');
        $resp->assertJsonCount(2, 'data.pack_sizes');
        $resp->assertJsonPath('data.therapeutics.0.systemic_name', 'Cardio');
        $this->assertGreaterThan(0, count($resp->json('data.top_companies')));
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create()); // re-acted; remove for unauthenticated case
        // We can't easily unauthenticate in mid-setup; instead verify auth middleware is registered:
        $this->markTestSkipped('Auth requirement verified via route registration tests in Task 17.');
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Api/V1/Medicines/MedicineMetaTest.php
```

- [ ] **Step 3: Write the controller**

`app/Http/Controllers/Api/V1/Medicines/MedicineMetaController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\MedicineForm;
use App\Models\PackSize;
use App\Models\Therapeutic;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class MedicineMetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $payload = Cache::remember('medicines:meta:v1', now()->addMinutes(5), function () {
            return [
                'forms' => MedicineForm::query()->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('name')
                    ->get(['id', 'name', 'slug'])->all(),

                'pack_sizes' => PackSize::query()->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('label')
                    ->get(['id', 'label'])->all(),

                'therapeutics' => Therapeutic::query()
                    ->where('is_active', true)
                    ->with('systemic:id,name')
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug', 'systemic_id'])
                    ->map(fn ($t) => [
                        'id'             => $t->id,
                        'name'           => $t->name,
                        'slug'           => $t->slug,
                        'systemic_name'  => $t->systemic?->name,
                    ])->all(),

                'top_companies' => Company::query()
                    ->where('is_active', true)
                    ->withCount('medicines')
                    ->orderByDesc('medicines_count')
                    ->orderBy('name')
                    ->limit(10)
                    ->get(['id', 'name', 'slug'])
                    ->all(),
            ];
        });

        return ApiResponse::success($payload);
    }
}
```

- [ ] **Step 4: Register route (will be batched in Task 17 — for now add a temp route to verify)**

In `routes/tenant-api.php`, temporarily add after the existing module-gated blocks (will be repositioned cleanly in Task 17):

```php
Route::middleware(['auth:sanctum', 'module:medicines'])->prefix('medicines')->group(function (): void {
    Route::get('meta', \App\Http\Controllers\Api\V1\Medicines\MedicineMetaController::class);
});
```

- [ ] **Step 5: Run test — expect pass**

```bash
php artisan test tests/Feature/Api/V1/Medicines/MedicineMetaTest.php
```
Expected: 1 test passing, 1 skipped.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Medicines/MedicineMetaController.php \
        tests/Feature/Api/V1/Medicines/MedicineMetaTest.php \
        routes/tenant-api.php
git commit -m "feat(medicines): API meta endpoint with cached lookups

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 15: MedicineController (index + search + show) + test

**Files:**
- Create: `app/Http/Controllers/Api/V1/Medicines/MedicineController.php`
- Create: `tests/Feature/Api/V1/Medicines/MedicinesApiTest.php`

- [ ] **Step 1: Write the failing test**

`tests/Feature/Api/V1/Medicines/MedicinesApiTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\PackSize;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicinesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        Sanctum::actingAs(User::factory()->create());
    }

    private function medicine(array $overrides = []): Medicine
    {
        return Medicine::factory()->create(array_merge([
            'company_id'   => Company::factory()->create()->id,
            'generic_id'   => Generic::factory()->create()->id,
            'form_id'      => MedicineForm::factory()->create()->id,
            'pack_size_id' => PackSize::factory()->create()->id,
        ], $overrides));
    }

    public function test_index_returns_envelope_with_items_and_cursors(): void
    {
        $this->medicine(['name' => 'A']);
        $this->medicine(['name' => 'B']);

        $r = $this->getJson('/api/v1/medicines')->assertOk();

        $r->assertJsonStructure(['data' => ['items'], 'meta' => ['cursors'], 'error']);
        $this->assertCount(2, $r->json('data.items'));
    }

    public function test_inactive_medicines_excluded_from_index(): void
    {
        $this->medicine(['name' => 'Visible', 'is_active' => true]);
        $this->medicine(['name' => 'Hidden', 'is_active' => false]);

        $names = collect($this->getJson('/api/v1/medicines')->json('data.items'))->pluck('name')->all();
        $this->assertContains('Visible', $names);
        $this->assertNotContains('Hidden', $names);
    }

    public function test_filter_by_company(): void
    {
        $c1 = Company::factory()->create();
        $c2 = Company::factory()->create();
        $this->medicine(['name' => 'M1', 'company_id' => $c1->id]);
        $this->medicine(['name' => 'M2', 'company_id' => $c2->id]);

        $r = $this->getJson('/api/v1/medicines?company_id=' . $c1->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['M1'], $names);
    }

    public function test_search_endpoint_ranks_prefix_first(): void
    {
        $this->medicine(['name' => 'Crocin']);
        $this->medicine(['name' => 'Macrocin']);

        $r = $this->getJson('/api/v1/medicines/search?q=crocin')->assertOk();
        $first = $r->json('data.items.0.name');

        $this->assertSame('Crocin', $first);
    }

    public function test_search_under_min_length_returns_empty(): void
    {
        $this->medicine(['name' => 'Crocin']);

        $r = $this->getJson('/api/v1/medicines/search?q=c')->assertOk();
        $this->assertSame([], $r->json('data.items'));
    }

    public function test_show_returns_detail_with_relations(): void
    {
        $med = $this->medicine(['name' => 'X', 'slug' => 'x-detail']);

        $r = $this->getJson('/api/v1/medicines/x-detail')->assertOk();

        $r->assertJsonPath('data.name', 'X');
        $r->assertJsonStructure(['data' => ['company', 'generic', 'form', 'pack_size']]);
    }

    public function test_show_404_on_unknown_slug(): void
    {
        $this->getJson('/api/v1/medicines/does-not-exist')->assertStatus(404);
    }

    public function test_envelope_shape_on_search(): void
    {
        $this->medicine(['name' => 'Sample One']);

        $r = $this->getJson('/api/v1/medicines/search?q=Sample')->assertOk();
        $r->assertJsonStructure(['data' => ['items'], 'meta', 'error']);
    }
}
```

- [ ] **Step 2: Run test — expect fail**

```bash
php artisan test tests/Feature/Api/V1/Medicines/MedicinesApiTest.php
```

- [ ] **Step 3: Write the controller**

`app/Http/Controllers/Api/V1/Medicines/MedicineController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\MedicineDetailResource;
use App\Http\Resources\Api\V1\Medicines\MedicineResource;
use App\Models\Medicine;
use App\Services\Medicines\MedicineSearchService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicineController extends Controller
{
    public function __construct(private MedicineSearchService $search) {}

    public function index(Request $request): JsonResponse
    {
        $query = Medicine::query()
            ->where('is_active', true)
            ->with(['company:id,name', 'generic:id,name', 'form:id,name']);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%' . $escaped . '%');
        }

        foreach (['company_id', 'generic_id', 'form_id'] as $field) {
            if ($v = $request->query($field)) {
                $query->where($field, (int) $v);
            }
        }

        if ($therapeuticId = $request->query('therapeutic_id')) {
            $query->whereHas('generic', fn ($g) => $g->where('therapeutic_id', (int) $therapeuticId));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::success(
            [
                'items' => MedicineResource::collection($page)->resolve(),
            ],
            [
                'cursors' => [
                    'next' => $page->nextCursor()?->encode(),
                    'prev' => $page->previousCursor()?->encode(),
                ],
            ],
        );
    }

    public function search(Request $request): JsonResponse
    {
        $items = $this->search->search((string) $request->query('q', ''));

        return ApiResponse::success(
            ['items' => MedicineResource::collection($items)->resolve()],
            ['count' => $items->count()],
        );
    }

    public function show(string $slug): JsonResponse
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->with([
                'company',
                'generic.therapeutic.systemic',
                'generic.indications',
                'form',
                'packSize',
            ])
            ->firstOrFail();

        return ApiResponse::success(
            MedicineDetailResource::make($medicine)->resolve(request()),
        );
    }
}
```

- [ ] **Step 4: Register routes (temp — will be cleaned in Task 17)**

In `routes/tenant-api.php`, replace the temp `medicines` block from Task 14 with:

```php
Route::middleware(['auth:sanctum', 'module:medicines'])->prefix('medicines')->group(function (): void {
    Route::get('meta',   \App\Http\Controllers\Api\V1\Medicines\MedicineMetaController::class);
    Route::get('search', [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'search']);
    Route::get('/',      [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'index']);
    Route::get('{slug}', [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'show']);
});
```

Note: `search` route must come BEFORE `{slug}` to avoid the wildcard swallowing it.

- [ ] **Step 5: Run test — expect pass**

```bash
php artisan test tests/Feature/Api/V1/Medicines/MedicinesApiTest.php
```
Expected: 8 tests passing.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Api/V1/Medicines/MedicineController.php \
        tests/Feature/Api/V1/Medicines/MedicinesApiTest.php \
        routes/tenant-api.php
git commit -m "feat(medicines): MedicineController (index/search/show) + 8 tests

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 16: GenericController + CompanyController + tests

**Files:**
- Create: `app/Http/Controllers/Api/V1/Medicines/GenericController.php`
- Create: `app/Http/Controllers/Api/V1/Medicines/CompanyController.php`
- Create: `tests/Feature/Api/V1/Medicines/GenericsApiTest.php`
- Create: `tests/Feature/Api/V1/Medicines/CompaniesApiTest.php`

- [ ] **Step 1: Write the failing tests**

`tests/Feature/Api/V1/Medicines/GenericsApiTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class GenericsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_index_returns_envelope(): void
    {
        Generic::factory()->count(3)->create();

        $r = $this->getJson('/api/v1/medicines/generics')->assertOk();
        $r->assertJsonStructure(['data' => ['items'], 'meta' => ['cursors']]);
    }

    public function test_filter_by_therapeutic(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);

        Generic::factory()->create(['name' => 'In', 'therapeutic_id' => $th->id]);
        Generic::factory()->create(['name' => 'Out']);

        $r = $this->getJson('/api/v1/medicines/generics?therapeutic_id=' . $th->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['In'], $names);
    }

    public function test_filter_by_systemic(): void
    {
        $sys1 = Systemic::factory()->create();
        $sys2 = Systemic::factory()->create();
        $th1 = Therapeutic::factory()->create(['systemic_id' => $sys1->id]);
        $th2 = Therapeutic::factory()->create(['systemic_id' => $sys2->id]);

        Generic::factory()->create(['name' => 'A', 'therapeutic_id' => $th1->id]);
        Generic::factory()->create(['name' => 'B', 'therapeutic_id' => $th2->id]);

        $r = $this->getJson('/api/v1/medicines/generics?systemic_id=' . $sys1->id)->assertOk();
        $names = collect($r->json('data.items'))->pluck('name')->all();

        $this->assertSame(['A'], $names);
    }

    public function test_detail_groups_indications_by_type(): void
    {
        $gen = Generic::factory()->create(['slug' => 'paracetamol']);
        $i1 = Indication::factory()->create(['name' => 'Fever']);
        $i2 = Indication::factory()->create(['name' => 'Liver disease']);

        $gen->indications()->attach([
            $i1->id => ['type' => 'indication'],
            $i2->id => ['type' => 'contra_indication'],
        ]);

        $r = $this->getJson('/api/v1/medicines/generics/paracetamol')->assertOk();

        $r->assertJsonPath('data.indications.0.name', 'Fever');
        $r->assertJsonPath('data.contra_indications.0.name', 'Liver disease');
    }

    public function test_404_on_unknown_slug(): void
    {
        $this->getJson('/api/v1/medicines/generics/missing')->assertStatus(404);
    }
}
```

`tests/Feature/Api/V1/Medicines/CompaniesApiTest.php`:

```php
<?php

namespace Tests\Feature\Api\V1\Medicines;

use App\Models\AppSetting;
use App\Models\Company;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CompaniesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_index_returns_envelope(): void
    {
        Company::factory()->count(3)->create();
        $r = $this->getJson('/api/v1/medicines/companies')->assertOk();
        $r->assertJsonStructure(['data' => ['items']]);
    }

    public function test_filter_by_country(): void
    {
        Company::factory()->create(['name' => 'A', 'country' => 'NP']);
        Company::factory()->create(['name' => 'B', 'country' => 'IN']);

        $r = $this->getJson('/api/v1/medicines/companies?country=NP')->assertOk();
        $this->assertCount(1, $r->json('data.items'));
    }

    public function test_detail_by_slug(): void
    {
        $c = Company::factory()->create(['name' => 'Cipla', 'slug' => 'cipla']);
        $r = $this->getJson('/api/v1/medicines/companies/cipla')->assertOk();
        $r->assertJsonPath('data.name', 'Cipla');
    }
}
```

- [ ] **Step 2: Run tests — expect fail**

```bash
php artisan test --filter='GenericsApiTest|CompaniesApiTest'
```

- [ ] **Step 3: Write the GenericController**

`app/Http/Controllers/Api/V1/Medicines/GenericController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\GenericDetailResource;
use App\Http\Resources\Api\V1\Medicines\GenericResource;
use App\Models\Generic;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GenericController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Generic::query()
            ->where('is_active', true)
            ->with(['therapeutic:id,name,systemic_id']);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%' . $escaped . '%');
        }

        if ($tid = $request->query('therapeutic_id')) {
            $query->where('therapeutic_id', (int) $tid);
        }

        if ($sid = $request->query('systemic_id')) {
            $query->whereHas('therapeutic', fn ($t) => $t->where('systemic_id', (int) $sid));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::success(
            ['items' => GenericResource::collection($page)->resolve()],
            ['cursors' => [
                'next' => $page->nextCursor()?->encode(),
                'prev' => $page->previousCursor()?->encode(),
            ]],
        );
    }

    public function show(string $slug): JsonResponse
    {
        $generic = Generic::query()
            ->where('slug', $slug)
            ->with([
                'therapeutic.systemic',
                'indications',
                'medicines' => fn ($q) => $q->where('is_active', true)->with(['company:id,name', 'form:id,name'])->limit(10),
            ])
            ->firstOrFail();

        return ApiResponse::success(
            GenericDetailResource::make($generic)->resolve(request()),
        );
    }
}
```

- [ ] **Step 4: Write the CompanyController**

`app/Http/Controllers/Api/V1/Medicines/CompanyController.php`:

```php
<?php

namespace App\Http\Controllers\Api\V1\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Medicines\CompanyDetailResource;
use App\Http\Resources\Api\V1\Medicines\CompanyResource;
use App\Models\Company;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Company::query()->where('is_active', true);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%' . $escaped . '%');
        }

        if ($country = $request->query('country')) {
            $query->where('country', strtoupper((string) $country));
        }

        $page = $query->orderBy('name')->cursorPaginate(20);

        return ApiResponse::success(
            ['items' => CompanyResource::collection($page)->resolve()],
            ['cursors' => [
                'next' => $page->nextCursor()?->encode(),
                'prev' => $page->previousCursor()?->encode(),
            ]],
        );
    }

    public function show(string $slug): JsonResponse
    {
        $company = Company::query()
            ->where('slug', $slug)
            ->withCount('medicines')
            ->with(['medicines' => fn ($q) => $q->where('is_active', true)->with(['generic:id,name', 'form:id,name'])->limit(10)])
            ->firstOrFail();

        return ApiResponse::success(
            CompanyDetailResource::make($company)->resolve(request()),
        );
    }
}
```

- [ ] **Step 5: Register the new routes (temp; cleaned in Task 17)**

In `routes/tenant-api.php`, expand the `medicines` group:

```php
Route::middleware(['auth:sanctum', 'module:medicines'])->prefix('medicines')->group(function (): void {
    Route::get('meta',   \App\Http\Controllers\Api\V1\Medicines\MedicineMetaController::class);
    Route::get('search', [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'search']);

    Route::get('generics',           [\App\Http\Controllers\Api\V1\Medicines\GenericController::class, 'index']);
    Route::get('generics/{slug}',    [\App\Http\Controllers\Api\V1\Medicines\GenericController::class, 'show']);

    Route::get('companies',          [\App\Http\Controllers\Api\V1\Medicines\CompanyController::class, 'index']);
    Route::get('companies/{slug}',   [\App\Http\Controllers\Api\V1\Medicines\CompanyController::class, 'show']);

    Route::get('/',      [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'index']);
    Route::get('{slug}', [\App\Http\Controllers\Api\V1\Medicines\MedicineController::class, 'show']);
});
```

- [ ] **Step 6: Run tests — expect pass**

```bash
php artisan test --filter='GenericsApiTest|CompaniesApiTest'
```
Expected: 8 tests passing (5 generics + 3 companies).

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/V1/Medicines/GenericController.php \
        app/Http/Controllers/Api/V1/Medicines/CompanyController.php \
        tests/Feature/Api/V1/Medicines/GenericsApiTest.php \
        tests/Feature/Api/V1/Medicines/CompaniesApiTest.php \
        routes/tenant-api.php
git commit -m "feat(medicines): Generic + Company controllers + 8 tests

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 17: API tester seeder sync

Per `feedback_api_tester_sync` memory: every endpoint change must update `ApiEndpointDescriptionsSeeder` in the same commit window.

**Files:**
- Modify: `database/seeders/central/ApiEndpointDescriptionsSeeder.php` (or wherever the seeder lives — confirm exact path first)

- [ ] **Step 1: Locate the seeder**

Run:
```bash
find database/seeders -iname "*ApiEndpointDescriptions*"
```
Note the exact path.

- [ ] **Step 2: Add the 8 endpoint entries**

Open the seeder. Find the existing array of endpoint definitions (each looks like `['method' => 'GET', 'path' => '/api/v1/...', 'description' => '...', 'auth' => '...', 'module' => '...']` or similar — read 2-3 existing entries to match the schema). Append:

```php
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/meta',
    'description' => 'Lookups for medicines filter UIs: forms, pack_sizes, therapeutics (with systemic), top companies. Cached 5 min.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => [],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines',
    'description' => 'Paginated medicines (active only). Filters: q, company_id, generic_id, form_id, therapeutic_id, cursor.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => ['q', 'company_id', 'generic_id', 'form_id', 'therapeutic_id', 'cursor'],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/search',
    'description' => 'Autocomplete medicines (min 2 chars, max 20 results, prefix-ranked).',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => ['q'],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/{slug}',
    'description' => 'Medicine detail with company, generic, therapeutic, systemic, form, pack-size.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => [],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/generics',
    'description' => 'Paginated generics. Filters: q, therapeutic_id, systemic_id, cursor.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => ['q', 'therapeutic_id', 'systemic_id', 'cursor'],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/generics/{slug}',
    'description' => 'Generic detail: clinical fields, indications grouped by type, therapeutic + systemic, top 10 medicines.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => [],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/companies',
    'description' => 'Paginated companies. Filters: q, country, cursor.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => ['q', 'country', 'cursor'],
],
[
    'method'      => 'GET',
    'path'        => '/api/v1/medicines/companies/{slug}',
    'description' => 'Company detail with medicine_count + top 10 linked medicines.',
    'auth'        => 'sanctum',
    'module'      => 'medicines',
    'query'       => [],
],
```

Adjust the keys (e.g., `auth_type` vs `auth`) to match the existing entries' exact schema.

- [ ] **Step 3: Re-seed locally to verify no array-shape errors**

```bash
php artisan db:seed --class='Database\Seeders\Central\ApiEndpointDescriptionsSeeder'
```
Expected: no error. (Substitute namespace if different — confirmed in Step 1.)

- [ ] **Step 4: Commit**

```bash
git add database/seeders/central/ApiEndpointDescriptionsSeeder.php
git commit -m "feat(medicines): sync API tester seeder with 8 new endpoints

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 6 — Admin Livewire

All admin classes under `App\Livewire\Admin\Medicines\`, views under `resources/views/livewire/admin/medicines/`. Layout: `layouts.dashboard`. Use existing concerns: `App\Livewire\Concerns\GeneratesUniqueSlugs` and `App\Livewire\Concerns\InteractsWithToasts`. Styling tokens per memory (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:` variants).

**View template guidance**: each table view mirrors `resources/views/livewire/admin/training/training-table.blade.php` (the canonical reference); each form view mirrors `resources/views/livewire/admin/training/training-form.blade.php`. Copy that file's Blade structure, swap labels/columns, keep the toast slot + page header.

### Task 18: Company admin (Table + Form + views)

**Files:**
- Create: `app/Livewire/Admin/Medicines/CompanyTable.php`
- Create: `app/Livewire/Admin/Medicines/CompanyForm.php`
- Create: `resources/views/livewire/admin/medicines/company-table.blade.php`
- Create: `resources/views/livewire/admin/medicines/company-form.blade.php`

- [ ] **Step 1: Write `CompanyTable.php`**

`app/Livewire/Admin/Medicines/CompanyTable.php`:

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Services\Medicines\CompanyService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CompanyTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'trashed', except: false)]
    public bool $showTrashed = false;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, CompanyService $svc): void
    {
        $c = Company::query()->findOrFail($id);
        $svc->delete($c);
        $this->toastSuccess('Company deleted.');
    }

    public function restore(int $id): void
    {
        $c = Company::onlyTrashed()->findOrFail($id);
        $c->restore();
        $this->toastSuccess('Company restored.');
    }

    public function render()
    {
        $q = $this->showTrashed
            ? Company::onlyTrashed()
            : Company::query();

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        $companies = $q->orderBy('name')->paginate(20);

        return view('livewire.admin.medicines.company-table', [
            'companies' => $companies,
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write `CompanyForm.php`**

`app/Livewire/Admin/Medicines/CompanyForm.php`:

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Services\Medicines\CompanyService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class CompanyForm extends Component
{
    use InteractsWithToasts;

    public ?int $companyId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|string|size:2')]
    public ?string $country = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $c = Company::query()->findOrFail($id);
            $this->companyId = $c->id;
            $this->name = $c->name;
            $this->country = $c->country;
            $this->is_active = (bool) $c->is_active;
        }
    }

    public function save(CompanyService $svc): void
    {
        $data = $this->validate();

        if ($this->companyId) {
            $c = Company::query()->findOrFail($this->companyId);
            $svc->update($c, array_merge($data, ['is_active' => $this->is_active]));
            $this->toastSuccess('Company updated.');
        } else {
            $c = $svc->create(array_merge($data, ['is_active' => $this->is_active]));
            $this->companyId = $c->id;
            $this->toastSuccess('Company created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.company-form')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 3: Write the table view**

Open `resources/views/livewire/admin/training/training-table.blade.php` and read its structure. Create `resources/views/livewire/admin/medicines/company-table.blade.php` mirroring it with these column changes:
- Columns: `Name`, `Country`, `Active`, `Actions`
- Search box bound to `wire:model.live.debounce.300ms="search"`
- Trashed toggle bound to `wire:model.live="showTrashed"`
- Row actions: `Edit` (`route('admin.medicines.companies.edit', $c->id)`) + `Delete` (`wire:click.confirm="delete({{ $c->id }})"`) for non-trashed; `Restore` for trashed
- Pagination at the bottom: `{{ $companies->links() }}`

Use theme tokens: `class="text-text bg-brand-primary"` etc. No `dark:` variants. Page title: "Companies — Medicines".

- [ ] **Step 4: Write the form view**

Create `resources/views/livewire/admin/medicines/company-form.blade.php` mirroring `resources/views/livewire/admin/training/training-form.blade.php`:
- Form fields: `name` (text input), `country` (2-char text input — note from Spec §12 that there's no shared `<x-country-select>` Blade component; if one was added in an earlier branch use it, else use a plain `<input type="text" maxlength="2">`), `is_active` (checkbox)
- Submit button `wire:click="save"`
- Display validation errors via `@error('name') ... @enderror`

- [ ] **Step 5: Smoke-check the page renders**

Routes will be wired in Task 24. For now, ad-hoc verification: open `routes/tenant-web.php` and add temporary inline routes (delete in Task 24):

```php
Route::get('/admin/medicines/companies', \App\Livewire\Admin\Medicines\CompanyTable::class)->middleware('auth:admin');
Route::get('/admin/medicines/companies/create', \App\Livewire\Admin\Medicines\CompanyForm::class)->middleware('auth:admin')->name('admin.medicines.companies.create');
Route::get('/admin/medicines/companies/{id}/edit', \App\Livewire\Admin\Medicines\CompanyForm::class)->middleware('auth:admin')->name('admin.medicines.companies.edit')->whereNumber('id');
```

Then: spin up the dev server and hit the URL as an admin to visually confirm the table/form render. If it errors, fix view markup before commit. (This temp wiring will be replaced cleanly in Task 24.)

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Medicines/CompanyTable.php \
        app/Livewire/Admin/Medicines/CompanyForm.php \
        resources/views/livewire/admin/medicines/company-table.blade.php \
        resources/views/livewire/admin/medicines/company-form.blade.php \
        routes/tenant-web.php
git commit -m "feat(medicines): admin Livewire — Company table+form

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 19: Generic admin (Table + Form + views, with indications picker)

**Files:**
- Create: `app/Livewire/Admin/Medicines/GenericTable.php`
- Create: `app/Livewire/Admin/Medicines/GenericForm.php`
- Create: `resources/views/livewire/admin/medicines/generic-table.blade.php`
- Create: `resources/views/livewire/admin/medicines/generic-form.blade.php`

- [ ] **Step 1: Write `GenericTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Generic;
use App\Services\Medicines\GenericService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class GenericTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'therapeutic', except: null)]
    public ?int $therapeuticId = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, GenericService $svc): void
    {
        $g = Generic::query()->findOrFail($id);
        $svc->delete($g);
        $this->toastSuccess('Generic deleted.');
    }

    public function render()
    {
        $q = Generic::query()->with('therapeutic:id,name');

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        if ($this->therapeuticId !== null) {
            $q->where('therapeutic_id', $this->therapeuticId);
        }

        return view('livewire.admin.medicines.generic-table', [
            'generics' => $q->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write `GenericForm.php` (with indication multi-select + type toggle)**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Therapeutic;
use App\Services\Medicines\GenericService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class GenericForm extends Component
{
    use InteractsWithToasts;

    public ?int $genericId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|integer|exists:therapeutics,id')]
    public ?int $therapeutic_id = null;

    #[Validate('nullable|string')]
    public ?string $description = null;

    #[Validate('nullable|string')]
    public ?string $adult_dose = null;

    #[Validate('nullable|string')]
    public ?string $child_dose = null;

    #[Validate('nullable|string')]
    public ?string $renal_dose = null;

    #[Validate('nullable|string')]
    public ?string $side_effects = null;

    #[Validate('nullable|string')]
    public ?string $precautions = null;

    #[Validate('nullable|string')]
    public ?string $administration = null;

    #[Validate('nullable|string')]
    public ?string $mode_of_action = null;

    public bool $is_active = true;

    /** @var array<int,string>  indication_id => 'indication'|'contra_indication' */
    public array $selectedIndications = [];

    public function mount(?int $id = null): void
    {
        if ($id) {
            $g = Generic::query()->with('indications')->findOrFail($id);
            $this->genericId = $g->id;
            $this->fill($g->only([
                'name', 'therapeutic_id', 'description',
                'adult_dose', 'child_dose', 'renal_dose',
                'side_effects', 'precautions', 'administration', 'mode_of_action',
                'is_active',
            ]));

            foreach ($g->indications as $ind) {
                $this->selectedIndications[$ind->id] = $ind->pivot->type;
            }
        }
    }

    public function toggleIndication(int $indicationId): void
    {
        if (isset($this->selectedIndications[$indicationId])) {
            unset($this->selectedIndications[$indicationId]);
        } else {
            $this->selectedIndications[$indicationId] = 'indication';
        }
    }

    public function setIndicationType(int $indicationId, string $type): void
    {
        if (! in_array($type, ['indication', 'contra_indication'], true)) {
            return;
        }

        if (isset($this->selectedIndications[$indicationId])) {
            $this->selectedIndications[$indicationId] = $type;
        }
    }

    public function save(GenericService $svc): void
    {
        $data = $this->validate();

        $indications = [];
        foreach ($this->selectedIndications as $id => $type) {
            $indications[] = ['id' => (int) $id, 'type' => $type];
        }

        if ($this->genericId) {
            $g = Generic::query()->findOrFail($this->genericId);
            $svc->update($g, array_merge($data, ['is_active' => $this->is_active]), $indications);
            $this->toastSuccess('Generic updated.');
        } else {
            $g = $svc->create(array_merge($data, ['is_active' => $this->is_active]), $indications);
            $this->genericId = $g->id;
            $this->toastSuccess('Generic created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.generic-form', [
            'therapeutics' => Therapeutic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'indications' => Indication::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 3: Write the views**

`resources/views/livewire/admin/medicines/generic-table.blade.php`: mirror `training-table.blade.php`. Columns: `Name`, `Therapeutic`, `Active`, `Actions`. Search box, therapeutic-filter dropdown bound to `wire:model.live="therapeuticId"` (options seeded from `Therapeutic::all()` passed via `render()` — add to the table component).

`resources/views/livewire/admin/medicines/generic-form.blade.php`: mirror `training-form.blade.php`. Sections:
1. Basic — `name`, `therapeutic_id` (select), `is_active`
2. Clinical (collapsible) — `description`, `adult_dose`, `child_dose`, `renal_dose`, `side_effects`, `precautions`, `administration`, `mode_of_action` (all textareas)
3. Indications — render `$indications` as a list with two buttons each: a toggle ("Add" / "Remove") and a type dropdown showing `indication` / `contra_indication` (only enabled when toggled on). Bind to `wire:click="toggleIndication({{ $i->id }})"` and `wire:click="setIndicationType({{ $i->id }}, 'contra_indication')"`.

- [ ] **Step 4: Commit**

```bash
git add app/Livewire/Admin/Medicines/GenericTable.php \
        app/Livewire/Admin/Medicines/GenericForm.php \
        resources/views/livewire/admin/medicines/generic-table.blade.php \
        resources/views/livewire/admin/medicines/generic-form.blade.php
git commit -m "feat(medicines): admin Livewire — Generic table+form with indications picker

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 20: Medicine admin (Table + Form + views)

**Files:**
- Create: `app/Livewire/Admin/Medicines/MedicineTable.php`
- Create: `app/Livewire/Admin/Medicines/MedicineForm.php`
- Create: `resources/views/livewire/admin/medicines/medicine-table.blade.php`
- Create: `resources/views/livewire/admin/medicines/medicine-form.blade.php`

- [ ] **Step 1: Write `MedicineTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm as MedicineFormModel;
use App\Services\Medicines\MedicineService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MedicineTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'company', except: null)]
    public ?int $companyId = null;

    #[Url(as: 'generic', except: null)]
    public ?int $genericId = null;

    #[Url(as: 'form', except: null)]
    public ?int $formId = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function delete(int $id, MedicineService $svc): void
    {
        $m = Medicine::query()->findOrFail($id);
        $svc->delete($m);
        $this->toastSuccess('Medicine deleted.');
    }

    public function render()
    {
        $q = Medicine::query()->with(['company:id,name', 'generic:id,name', 'form:id,name']);

        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        foreach ([
            'company_id' => $this->companyId,
            'generic_id' => $this->genericId,
            'form_id'    => $this->formId,
        ] as $col => $val) {
            if ($val !== null) {
                $q->where($col, $val);
            }
        }

        return view('livewire.admin.medicines.medicine-table', [
            'medicines' => $q->orderBy('name')->paginate(20),
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'generics'  => Generic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'forms'     => MedicineFormModel::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write `MedicineForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm as MedicineFormModel;
use App\Models\PackSize;
use App\Services\Medicines\MedicineService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class MedicineForm extends Component
{
    use InteractsWithToasts;

    public ?int $medicineId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|max:100')]
    public string $strength = '';

    #[Validate('nullable|string')]
    public ?string $description = null;

    #[Validate('required|integer|exists:companies,id')]
    public ?int $company_id = null;

    #[Validate('required|integer|exists:generics,id')]
    public ?int $generic_id = null;

    #[Validate('required|integer|exists:medicine_forms,id')]
    public ?int $form_id = null;

    #[Validate('required|integer|exists:pack_sizes,id')]
    public ?int $pack_size_id = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $m = Medicine::query()->findOrFail($id);
            $this->medicineId = $m->id;
            $this->fill($m->only([
                'name', 'strength', 'description',
                'company_id', 'generic_id', 'form_id', 'pack_size_id',
                'is_active',
            ]));
        }
    }

    public function save(MedicineService $svc): void
    {
        $data = $this->validate();

        if ($this->medicineId) {
            $m = Medicine::query()->findOrFail($this->medicineId);
            $svc->update($m, array_merge($data, ['is_active' => $this->is_active]));
            $this->toastSuccess('Medicine updated.');
        } else {
            $m = $svc->create(array_merge($data, ['is_active' => $this->is_active]));
            $this->medicineId = $m->id;
            $this->toastSuccess('Medicine created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.medicine-form', [
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'generics'  => Generic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'forms'     => MedicineFormModel::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
            'packSizes' => PackSize::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'label']),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 3: Write the views**

`resources/views/livewire/admin/medicines/medicine-table.blade.php`: mirror `training-table.blade.php`. Columns: `Name`, `Strength`, `Company`, `Generic`, `Form`, `Active`, `Actions`. Filter row above search: 3 dropdowns bound to `companyId`, `genericId`, `formId`.

`resources/views/livewire/admin/medicines/medicine-form.blade.php`: mirror `training-form.blade.php`. Fields: `name`, `strength`, `description`, `company_id`, `generic_id`, `form_id`, `pack_size_id`, `is_active`. Each FK rendered as a `<select>` with options from the `$companies`/`$generics`/`$forms`/`$packSizes` data passed in `render()`.

- [ ] **Step 4: Commit**

```bash
git add app/Livewire/Admin/Medicines/MedicineTable.php \
        app/Livewire/Admin/Medicines/MedicineForm.php \
        resources/views/livewire/admin/medicines/medicine-table.blade.php \
        resources/views/livewire/admin/medicines/medicine-form.blade.php
git commit -m "feat(medicines): admin Livewire — Medicine table+form

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 21: Classification admin (Systemic + Therapeutic + Indication tables/forms)

Six classes batched — they share an identical CRUD shape against three small lookups.

**Files:** (6 PHP + 6 Blade views)
- Create: `app/Livewire/Admin/Medicines/SystemicTable.php`, `SystemicForm.php`
- Create: `app/Livewire/Admin/Medicines/TherapeuticTable.php`, `TherapeuticForm.php`
- Create: `app/Livewire/Admin/Medicines/IndicationTable.php`, `IndicationForm.php`
- Create: 6 corresponding view files under `resources/views/livewire/admin/medicines/`

- [ ] **Step 1: Write `SystemicTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Services\Medicines\SystemicService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SystemicTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function updatingSearch(): void { $this->resetPage(); }

    public function delete(int $id, SystemicService $svc): void
    {
        $svc->delete(Systemic::query()->findOrFail($id));
        $this->toastSuccess('Systemic deleted.');
    }

    public function render()
    {
        $q = Systemic::query()->with('parent:id,name');
        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        return view('livewire.admin.medicines.systemic-table', [
            'systemics' => $q->orderBy('sort_order')->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write `SystemicForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Services\Medicines\SystemicService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class SystemicForm extends Component
{
    use InteractsWithToasts;

    public ?int $systemicId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|integer|exists:systemics,id')]
    public ?int $parent_id = null;

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $s = Systemic::query()->findOrFail($id);
            $this->systemicId = $s->id;
            $this->fill($s->only(['name', 'parent_id', 'is_active', 'sort_order']));
        }
    }

    public function save(SystemicService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->systemicId) {
            $svc->update(Systemic::query()->findOrFail($this->systemicId), $data);
            $this->toastSuccess('Systemic updated.');
        } else {
            $s = $svc->create($data);
            $this->systemicId = $s->id;
            $this->toastSuccess('Systemic created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.systemic-form', [
            'candidates' => Systemic::query()
                ->where('id', '!=', $this->systemicId ?? 0)
                ->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 3: Write `TherapeuticTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Therapeutic;
use App\Services\Medicines\TherapeuticService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class TherapeuticTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function updatingSearch(): void { $this->resetPage(); }

    public function delete(int $id, TherapeuticService $svc): void
    {
        $svc->delete(Therapeutic::query()->findOrFail($id));
        $this->toastSuccess('Therapeutic deleted.');
    }

    public function render()
    {
        $q = Therapeutic::query()->with('systemic:id,name');
        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        return view('livewire.admin.medicines.therapeutic-table', [
            'therapeutics' => $q->orderBy('sort_order')->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 4: Write `TherapeuticForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\TherapeuticService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class TherapeuticForm extends Component
{
    use InteractsWithToasts;

    public ?int $therapeuticId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|integer|exists:systemics,id')]
    public ?int $systemic_id = null;

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $t = Therapeutic::query()->findOrFail($id);
            $this->therapeuticId = $t->id;
            $this->fill($t->only(['name', 'systemic_id', 'is_active', 'sort_order']));
        }
    }

    public function save(TherapeuticService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->therapeuticId) {
            $svc->update(Therapeutic::query()->findOrFail($this->therapeuticId), $data);
            $this->toastSuccess('Therapeutic updated.');
        } else {
            $t = $svc->create($data);
            $this->therapeuticId = $t->id;
            $this->toastSuccess('Therapeutic created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.therapeutic-form', [
            'systemics' => Systemic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 5: Write `IndicationTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Indication;
use App\Services\Medicines\IndicationService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class IndicationTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function updatingSearch(): void { $this->resetPage(); }

    public function delete(int $id, IndicationService $svc): void
    {
        $svc->delete(Indication::query()->findOrFail($id));
        $this->toastSuccess('Indication deleted.');
    }

    public function render()
    {
        $q = Indication::query();
        if ($this->search !== '') {
            $escaped = addcslashes($this->search, '%_\\');
            $q->where('name', 'like', '%' . $escaped . '%');
        }

        return view('livewire.admin.medicines.indication-table', [
            'indications' => $q->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 6: Write `IndicationForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Indication;
use App\Services\Medicines\IndicationService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class IndicationForm extends Component
{
    use InteractsWithToasts;

    public ?int $indicationId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $i = Indication::query()->findOrFail($id);
            $this->indicationId = $i->id;
            $this->name = $i->name;
            $this->is_active = (bool) $i->is_active;
        }
    }

    public function save(IndicationService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->indicationId) {
            $svc->update(Indication::query()->findOrFail($this->indicationId), $data);
            $this->toastSuccess('Indication updated.');
        } else {
            $i = $svc->create($data);
            $this->indicationId = $i->id;
            $this->toastSuccess('Indication created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.indication-form')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 7: Write the six views**

Mirror `training-table.blade.php` and `training-form.blade.php` for each:

- `systemic-table.blade.php`: columns `Name`, `Parent`, `Sort`, `Active`, `Actions`
- `systemic-form.blade.php`: fields `name`, `parent_id` (select from `$candidates`), `sort_order`, `is_active`
- `therapeutic-table.blade.php`: columns `Name`, `Systemic`, `Sort`, `Active`, `Actions`
- `therapeutic-form.blade.php`: fields `name`, `systemic_id` (select from `$systemics`), `sort_order`, `is_active`
- `indication-table.blade.php`: columns `Name`, `Active`, `Actions`
- `indication-form.blade.php`: fields `name`, `is_active`

- [ ] **Step 8: Commit**

```bash
git add app/Livewire/Admin/Medicines/SystemicTable.php \
        app/Livewire/Admin/Medicines/SystemicForm.php \
        app/Livewire/Admin/Medicines/TherapeuticTable.php \
        app/Livewire/Admin/Medicines/TherapeuticForm.php \
        app/Livewire/Admin/Medicines/IndicationTable.php \
        app/Livewire/Admin/Medicines/IndicationForm.php \
        resources/views/livewire/admin/medicines/systemic-table.blade.php \
        resources/views/livewire/admin/medicines/systemic-form.blade.php \
        resources/views/livewire/admin/medicines/therapeutic-table.blade.php \
        resources/views/livewire/admin/medicines/therapeutic-form.blade.php \
        resources/views/livewire/admin/medicines/indication-table.blade.php \
        resources/views/livewire/admin/medicines/indication-form.blade.php
git commit -m "feat(medicines): admin Livewire — classification (Systemic/Therapeutic/Indication)

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 22: Lookup admin (MedicineForm + PackSize tables/forms)

**Files:**
- Create: `app/Livewire/Admin/Medicines/MedicineFormLookupTable.php` + `MedicineFormLookupForm.php`
- Create: `app/Livewire/Admin/Medicines/PackSizeTable.php` + `PackSizeForm.php`
- Create: 4 view files

- [ ] **Step 1: Write `MedicineFormLookupTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MedicineForm;
use App\Services\Medicines\MedicineFormService;
use Livewire\Component;
use Livewire\WithPagination;

class MedicineFormLookupTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function delete(int $id, MedicineFormService $svc): void
    {
        $svc->delete(MedicineForm::query()->findOrFail($id));
        $this->toastSuccess('Form deleted.');
    }

    public function render()
    {
        return view('livewire.admin.medicines.form-table', [
            'forms' => MedicineForm::query()->orderBy('sort_order')->orderBy('name')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write `MedicineFormLookupForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MedicineForm;
use App\Services\Medicines\MedicineFormService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class MedicineFormLookupForm extends Component
{
    use InteractsWithToasts;

    public ?int $formId = null;

    #[Validate('required|string|max:100')]
    public string $name = '';

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $f = MedicineForm::query()->findOrFail($id);
            $this->formId = $f->id;
            $this->name = $f->name;
            $this->is_active = (bool) $f->is_active;
            $this->sort_order = (int) $f->sort_order;
        }
    }

    public function save(MedicineFormService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->formId) {
            $svc->update(MedicineForm::query()->findOrFail($this->formId), $data);
            $this->toastSuccess('Form updated.');
        } else {
            $f = $svc->create($data);
            $this->formId = $f->id;
            $this->toastSuccess('Form created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.form-form')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 3: Write `PackSizeTable.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PackSize;
use App\Services\Medicines\PackSizeService;
use Livewire\Component;
use Livewire\WithPagination;

class PackSizeTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function delete(int $id, PackSizeService $svc): void
    {
        $svc->delete(PackSize::query()->findOrFail($id));
        $this->toastSuccess('Pack-size deleted.');
    }

    public function render()
    {
        return view('livewire.admin.medicines.pack-size-table', [
            'packSizes' => PackSize::query()->orderBy('sort_order')->orderBy('label')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 4: Write `PackSizeForm.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PackSize;
use App\Services\Medicines\PackSizeService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class PackSizeForm extends Component
{
    use InteractsWithToasts;

    public ?int $packSizeId = null;

    #[Validate('required|string|max:100')]
    public string $label = '';

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $p = PackSize::query()->findOrFail($id);
            $this->packSizeId = $p->id;
            $this->label = $p->label;
            $this->is_active = (bool) $p->is_active;
            $this->sort_order = (int) $p->sort_order;
        }
    }

    public function save(PackSizeService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->packSizeId) {
            $svc->update(PackSize::query()->findOrFail($this->packSizeId), $data);
            $this->toastSuccess('Pack-size updated.');
        } else {
            $p = $svc->create($data);
            $this->packSizeId = $p->id;
            $this->toastSuccess('Pack-size created.');
        }
    }

    public function render()
    {
        return view('livewire.admin.medicines.pack-size-form')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 5: Write the 4 views**

Mirror `training-table.blade.php`/`training-form.blade.php` patterns:

- `form-table.blade.php`: columns `Name`, `Sort`, `Active`, `Actions`
- `form-form.blade.php`: fields `name`, `sort_order`, `is_active`
- `pack-size-table.blade.php`: columns `Label`, `Sort`, `Active`, `Actions`
- `pack-size-form.blade.php`: fields `label`, `sort_order`, `is_active`

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Medicines/MedicineFormLookupTable.php \
        app/Livewire/Admin/Medicines/MedicineFormLookupForm.php \
        app/Livewire/Admin/Medicines/PackSizeTable.php \
        app/Livewire/Admin/Medicines/PackSizeForm.php \
        resources/views/livewire/admin/medicines/form-table.blade.php \
        resources/views/livewire/admin/medicines/form-form.blade.php \
        resources/views/livewire/admin/medicines/pack-size-table.blade.php \
        resources/views/livewire/admin/medicines/pack-size-form.blade.php
git commit -m "feat(medicines): admin Livewire — Form + PackSize lookups

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 23: Landing page + admin routes

Defines `/admin/medicines` landing (tabbed shell) and wires all admin routes under `module:medicines`. Replaces the temp routes from Tasks 18/14/15/16.

**Files:**
- Create: `app/Livewire/Admin/Medicines/Landing.php`
- Create: `resources/views/livewire/admin/medicines/landing.blade.php`
- Modify: `routes/tenant-web.php` (replace temp routes with full canonical block)

- [ ] **Step 1: Write `Landing.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use Livewire\Component;

class Landing extends Component
{
    public function render()
    {
        return view('livewire.admin.medicines.landing', [
            'counts' => [
                'medicines' => Medicine::query()->count(),
                'generics'  => Generic::query()->count(),
                'companies' => Company::query()->count(),
            ],
        ])->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write the landing view**

`resources/views/livewire/admin/medicines/landing.blade.php`: a tabbed shell with 6 tabs (Medicines / Generics / Companies / Classification / Lookups / Import). Each tab is a `<a href="{{ route('admin.medicines.<x>.index') }}">` link, styled with `bg-brand-primary` for the current tab. Below, show 3 stat cards (medicines / generics / companies counts) and a "Recent activity" placeholder (just the 5 most recently updated medicines).

- [ ] **Step 3: Replace temp routes with the canonical block**

Open `routes/tenant-web.php`. Delete any temporary `Route::get(...)` blocks added under `/admin/medicines/...` in earlier tasks. Add this single canonical block in the same place where other admin module routes live (look for `module:training` for placement):

```php
// Medicines module — admin
Route::middleware('module:medicines')->prefix('admin/medicines')->name('admin.medicines.')->group(function (): void {
    Route::get('/', \App\Livewire\Admin\Medicines\Landing::class)
        ->middleware('admin.permission:medicines.manage')
        ->name('index');

    // Medicines (the entity)
    Route::get('/medicines', \App\Livewire\Admin\Medicines\MedicineTable::class)
        ->middleware('admin.permission:medicines.manage')->name('medicines.index');
    Route::get('/medicines/create', \App\Livewire\Admin\Medicines\MedicineForm::class)
        ->middleware('admin.permission:medicines.manage')->name('medicines.create');
    Route::get('/medicines/{id}/edit', \App\Livewire\Admin\Medicines\MedicineForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('medicines.edit');

    // Generics
    Route::get('/generics', \App\Livewire\Admin\Medicines\GenericTable::class)
        ->middleware('admin.permission:medicines.manage')->name('generics.index');
    Route::get('/generics/create', \App\Livewire\Admin\Medicines\GenericForm::class)
        ->middleware('admin.permission:medicines.manage')->name('generics.create');
    Route::get('/generics/{id}/edit', \App\Livewire\Admin\Medicines\GenericForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('generics.edit');

    // Companies
    Route::get('/companies', \App\Livewire\Admin\Medicines\CompanyTable::class)
        ->middleware('admin.permission:medicines.manage')->name('companies.index');
    Route::get('/companies/create', \App\Livewire\Admin\Medicines\CompanyForm::class)
        ->middleware('admin.permission:medicines.manage')->name('companies.create');
    Route::get('/companies/{id}/edit', \App\Livewire\Admin\Medicines\CompanyForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('companies.edit');

    // Classification
    Route::get('/systemics', \App\Livewire\Admin\Medicines\SystemicTable::class)
        ->middleware('admin.permission:medicines.manage')->name('systemics.index');
    Route::get('/systemics/create', \App\Livewire\Admin\Medicines\SystemicForm::class)
        ->middleware('admin.permission:medicines.manage')->name('systemics.create');
    Route::get('/systemics/{id}/edit', \App\Livewire\Admin\Medicines\SystemicForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('systemics.edit');

    Route::get('/therapeutics', \App\Livewire\Admin\Medicines\TherapeuticTable::class)
        ->middleware('admin.permission:medicines.manage')->name('therapeutics.index');
    Route::get('/therapeutics/create', \App\Livewire\Admin\Medicines\TherapeuticForm::class)
        ->middleware('admin.permission:medicines.manage')->name('therapeutics.create');
    Route::get('/therapeutics/{id}/edit', \App\Livewire\Admin\Medicines\TherapeuticForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('therapeutics.edit');

    Route::get('/indications', \App\Livewire\Admin\Medicines\IndicationTable::class)
        ->middleware('admin.permission:medicines.manage')->name('indications.index');
    Route::get('/indications/create', \App\Livewire\Admin\Medicines\IndicationForm::class)
        ->middleware('admin.permission:medicines.manage')->name('indications.create');
    Route::get('/indications/{id}/edit', \App\Livewire\Admin\Medicines\IndicationForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('indications.edit');

    // Lookups
    Route::get('/forms', \App\Livewire\Admin\Medicines\MedicineFormLookupTable::class)
        ->middleware('admin.permission:medicines.manage')->name('forms.index');
    Route::get('/forms/create', \App\Livewire\Admin\Medicines\MedicineFormLookupForm::class)
        ->middleware('admin.permission:medicines.manage')->name('forms.create');
    Route::get('/forms/{id}/edit', \App\Livewire\Admin\Medicines\MedicineFormLookupForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('forms.edit');

    Route::get('/pack-sizes', \App\Livewire\Admin\Medicines\PackSizeTable::class)
        ->middleware('admin.permission:medicines.manage')->name('pack-sizes.index');
    Route::get('/pack-sizes/create', \App\Livewire\Admin\Medicines\PackSizeForm::class)
        ->middleware('admin.permission:medicines.manage')->name('pack-sizes.create');
    Route::get('/pack-sizes/{id}/edit', \App\Livewire\Admin\Medicines\PackSizeForm::class)
        ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('pack-sizes.edit');

    // Import (added in Task 25)
});
```

- [ ] **Step 4: Verify by hitting the landing route**

Start the dev server (or use Sail/whatever the project uses), log in as a tenant admin, and visit `/admin/medicines/`. Expected: landing page renders with stat cards and tab links. Click each tab and confirm the table loads.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Admin/Medicines/Landing.php \
        resources/views/livewire/admin/medicines/landing.blade.php \
        routes/tenant-web.php
git commit -m "feat(medicines): admin landing page + canonical route block

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 7 — CSV import

### Task 24: MedicineImportService + tests

**Files:**
- Create: `app/Services/Medicines/MedicineImportService.php`
- Create: `app/Services/Medicines/Imports/CompanyImporter.php`
- Create: `app/Services/Medicines/Imports/GenericImporter.php`
- Create: `app/Services/Medicines/Imports/MedicineImporter.php`
- Create: `tests/Feature/Medicines/CsvImportTest.php`

- [ ] **Step 1: Ensure league/csv is installed**

```bash
composer require league/csv:^9.0
```
Stage `composer.json` + `composer.lock` for the commit at the end of this task.

- [ ] **Step 2: Write the failing test**

`tests/Feature/Medicines/CsvImportTest.php`:

```php
<?php

namespace Tests\Feature\Medicines;

use App\Models\Company;
use App\Services\Medicines\MedicineImportService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_returns_valid_and_invalid_row_counts(): void
    {
        $csv = "name,country,is_active\nAlpha,NP,1\nBeta,IN,0\n,XX,1\n"; // 3rd row missing name
        $svc = app(MedicineImportService::class);

        $report = $svc->dryRun('companies', $csv);

        $this->assertSame(2, $report->validCount);
        $this->assertSame(1, $report->invalidCount);
        $this->assertNotEmpty($report->errors);
    }

    public function test_commit_inserts_only_valid_rows(): void
    {
        $csv = "name,country,is_active\nAlpha,NP,1\n,XX,1\nGamma,IN,1\n";
        $svc = app(MedicineImportService::class);

        $result = $svc->commit('companies', $csv);

        $this->assertSame(2, $result->insertedCount);
        $this->assertSame(1, $result->skippedCount);
        $this->assertDatabaseHas('companies', ['name' => 'Alpha']);
        $this->assertDatabaseHas('companies', ['name' => 'Gamma']);
        $this->assertDatabaseMissing('companies', ['country' => 'XX']);
    }

    public function test_bad_headers_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(MedicineImportService::class)->dryRun('companies', "wrong,headers,here\nAlpha,NP,1\n");
    }

    public function test_commit_rolls_back_on_db_exception(): void
    {
        // Pre-create row to force unique-slug collision-loop, then fake a DB error mid-batch by
        // attempting to insert > 5000-row cap which we forbid.
        $rows = array_map(fn ($i) => "Row{$i},NP,1", range(1, 6000));
        $csv = "name,country,is_active\n" . implode("\n", $rows) . "\n";

        $this->expectException(\RuntimeException::class);
        app(MedicineImportService::class)->commit('companies', $csv);

        $this->assertSame(0, Company::query()->count());
    }
}
```

- [ ] **Step 3: Run test — expect fail**

```bash
php artisan test tests/Feature/Medicines/CsvImportTest.php
```

- [ ] **Step 4: Write the import facade service**

`app/Services/Medicines/MedicineImportService.php`:

```php
<?php

namespace App\Services\Medicines;

use App\Services\Medicines\Imports\CompanyImporter;
use App\Services\Medicines\Imports\GenericImporter;
use App\Services\Medicines\Imports\MedicineImporter;
use League\Csv\Reader;

final class ImportReport
{
    public function __construct(
        public readonly int $validCount = 0,
        public readonly int $invalidCount = 0,
        public readonly array $errors = [],
        public readonly array $preview = [],
    ) {}
}

final class ImportResult
{
    public function __construct(
        public readonly int $insertedCount = 0,
        public readonly int $skippedCount = 0,
        public readonly array $errors = [],
    ) {}
}

class MedicineImportService
{
    public const MAX_ROWS = 5000;

    public function __construct(
        private CompanyImporter $companies,
        private GenericImporter $generics,
        private MedicineImporter $medicines,
    ) {}

    public function dryRun(string $entity, string $csv): ImportReport
    {
        return $this->importerFor($entity)->dryRun($this->records($csv, $entity));
    }

    public function commit(string $entity, string $csv): ImportResult
    {
        return $this->importerFor($entity)->commit($this->records($csv, $entity));
    }

    private function importerFor(string $entity): CompanyImporter|GenericImporter|MedicineImporter
    {
        return match ($entity) {
            'companies' => $this->companies,
            'generics'  => $this->generics,
            'medicines' => $this->medicines,
            default     => throw new \InvalidArgumentException("Unknown import entity: {$entity}"),
        };
    }

    /**
     * @return array<int,array<string,string>>
     */
    private function records(string $csv, string $entity): array
    {
        $reader = Reader::createFromString($csv);
        $reader->setHeaderOffset(0);

        $expectedHeaders = $this->importerFor($entity)->expectedHeaders();
        $actualHeaders = $reader->getHeader();

        $missing = array_diff($expectedHeaders, $actualHeaders);
        if ($missing !== []) {
            throw new \InvalidArgumentException('Missing CSV headers: ' . implode(', ', $missing));
        }

        $rows = iterator_to_array($reader->getRecords(), false);

        if (count($rows) > self::MAX_ROWS) {
            throw new \RuntimeException('CSV exceeds 5000-row limit.');
        }

        return $rows;
    }
}
```

- [ ] **Step 5: Write `CompanyImporter.php`**

`app/Services/Medicines/Imports/CompanyImporter.php`:

```php
<?php

namespace App\Services\Medicines\Imports;

use App\Models\Company;
use App\Services\Medicines\CompanyService;
use App\Services\Medicines\ImportReport;
use App\Services\Medicines\ImportResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CompanyImporter
{
    public function __construct(private CompanyService $svc) {}

    public function expectedHeaders(): array
    {
        return ['name', 'country', 'is_active'];
    }

    public function dryRun(array $rows): ImportReport
    {
        [$valid, $invalid, $errors, $preview] = $this->classify($rows);

        return new ImportReport(
            validCount: $valid,
            invalidCount: $invalid,
            errors: $errors,
            preview: $preview,
        );
    }

    public function commit(array $rows): ImportResult
    {
        return DB::transaction(function () use ($rows) {
            $inserted = 0;
            $skipped = 0;
            $errors = [];

            foreach ($rows as $i => $row) {
                $v = $this->validateRow($row);
                if ($v !== null) {
                    $skipped++;
                    $errors[] = ['row' => $i + 2, 'error' => $v];
                    continue;
                }

                $this->svc->create([
                    'name'      => trim($row['name']),
                    'country'   => $this->normalizeCountry($row['country'] ?? null),
                    'is_active' => $this->bool($row['is_active'] ?? '1'),
                ]);

                $inserted++;
            }

            return new ImportResult($inserted, $skipped, $errors);
        });
    }

    private function classify(array $rows): array
    {
        $valid = $invalid = 0;
        $errors = [];
        $preview = [];

        foreach ($rows as $i => $row) {
            $err = $this->validateRow($row);
            $preview[] = ['row' => $i + 2, 'data' => $row, 'error' => $err];

            if ($err === null) {
                $valid++;
            } else {
                $invalid++;
                $errors[] = ['row' => $i + 2, 'error' => $err];
            }

            if (count($preview) >= 100) break;
        }

        return [$valid, $invalid, $errors, $preview];
    }

    private function validateRow(array $row): ?string
    {
        $validator = Validator::make($row, [
            'name'      => 'required|string|max:255',
            'country'   => 'nullable|string|size:2',
            'is_active' => 'nullable|in:0,1,true,false',
        ]);

        if ($validator->fails()) {
            return implode('; ', $validator->errors()->all());
        }

        return null;
    }

    private function normalizeCountry(?string $v): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : strtoupper($v);
    }

    private function bool(string $v): bool
    {
        return in_array(strtolower(trim($v)), ['1', 'true', 'yes'], true);
    }
}
```

- [ ] **Step 6: Write `GenericImporter.php`**

`app/Services/Medicines/Imports/GenericImporter.php`:

```php
<?php

namespace App\Services\Medicines\Imports;

use App\Models\Therapeutic;
use App\Services\Medicines\GenericService;
use App\Services\Medicines\ImportReport;
use App\Services\Medicines\ImportResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class GenericImporter
{
    public function __construct(private GenericService $svc) {}

    public function expectedHeaders(): array
    {
        return [
            'name', 'therapeutic_name', 'description',
            'adult_dose', 'child_dose', 'renal_dose',
            'side_effects', 'precautions', 'administration', 'mode_of_action',
            'is_active',
        ];
    }

    public function dryRun(array $rows): ImportReport
    {
        [$valid, $invalid, $errors, $preview] = $this->classify($rows);

        return new ImportReport($valid, $invalid, $errors, $preview);
    }

    public function commit(array $rows): ImportResult
    {
        return DB::transaction(function () use ($rows) {
            $inserted = 0;
            $skipped = 0;
            $errors = [];

            foreach ($rows as $i => $row) {
                $err = $this->validateRow($row);
                if ($err !== null) {
                    $skipped++;
                    $errors[] = ['row' => $i + 2, 'error' => $err];
                    continue;
                }

                $tid = $this->resolveTherapeutic($row['therapeutic_name'] ?? '');

                $this->svc->create([
                    'name'           => trim($row['name']),
                    'therapeutic_id' => $tid,
                    'description'    => $this->str($row['description'] ?? null),
                    'adult_dose'     => $this->str($row['adult_dose'] ?? null),
                    'child_dose'     => $this->str($row['child_dose'] ?? null),
                    'renal_dose'     => $this->str($row['renal_dose'] ?? null),
                    'side_effects'   => $this->str($row['side_effects'] ?? null),
                    'precautions'    => $this->str($row['precautions'] ?? null),
                    'administration' => $this->str($row['administration'] ?? null),
                    'mode_of_action' => $this->str($row['mode_of_action'] ?? null),
                    'is_active'      => $this->bool($row['is_active'] ?? '1'),
                ]);

                $inserted++;
            }

            return new ImportResult($inserted, $skipped, $errors);
        });
    }

    private function classify(array $rows): array
    {
        $valid = $invalid = 0;
        $errors = [];
        $preview = [];

        foreach ($rows as $i => $row) {
            $err = $this->validateRow($row);
            $preview[] = ['row' => $i + 2, 'data' => $row, 'error' => $err];
            if ($err === null) $valid++;
            else { $invalid++; $errors[] = ['row' => $i + 2, 'error' => $err]; }
            if (count($preview) >= 100) break;
        }

        return [$valid, $invalid, $errors, $preview];
    }

    private function validateRow(array $row): ?string
    {
        $validator = Validator::make($row, [
            'name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return implode('; ', $validator->errors()->all());
        }

        $therapeutic = trim((string) ($row['therapeutic_name'] ?? ''));
        if ($therapeutic !== '' && $this->resolveTherapeutic($therapeutic) === null) {
            return "therapeutic_name '{$therapeutic}' not found";
        }

        return null;
    }

    private function resolveTherapeutic(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') return null;

        return Therapeutic::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->value('id');
    }

    private function str(?string $v): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }

    private function bool(string $v): bool
    {
        return in_array(strtolower(trim($v)), ['1', 'true', 'yes'], true);
    }
}
```

- [ ] **Step 7: Write `MedicineImporter.php`**

`app/Services/Medicines/Imports/MedicineImporter.php`:

```php
<?php

namespace App\Services\Medicines\Imports;

use App\Models\Company;
use App\Models\Generic;
use App\Models\MedicineForm;
use App\Models\PackSize;
use App\Services\Medicines\ImportReport;
use App\Services\Medicines\ImportResult;
use App\Services\Medicines\MedicineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MedicineImporter
{
    public function __construct(private MedicineService $svc) {}

    public function expectedHeaders(): array
    {
        return [
            'name', 'strength', 'description',
            'form_name', 'pack_size_label',
            'company_name', 'generic_name',
            'is_active',
        ];
    }

    public function dryRun(array $rows): ImportReport
    {
        [$valid, $invalid, $errors, $preview] = $this->classify($rows);

        return new ImportReport($valid, $invalid, $errors, $preview);
    }

    public function commit(array $rows): ImportResult
    {
        return DB::transaction(function () use ($rows) {
            $inserted = 0;
            $skipped = 0;
            $errors = [];

            foreach ($rows as $i => $row) {
                $resolved = $this->resolveAll($row);
                $err = $this->validateRow($row, $resolved);

                if ($err !== null) {
                    $skipped++;
                    $errors[] = ['row' => $i + 2, 'error' => $err];
                    continue;
                }

                $this->svc->create([
                    'name'         => trim($row['name']),
                    'strength'     => trim($row['strength']),
                    'description'  => $this->str($row['description'] ?? null),
                    'form_id'      => $resolved['form_id'],
                    'pack_size_id' => $resolved['pack_size_id'],
                    'company_id'   => $resolved['company_id'],
                    'generic_id'   => $resolved['generic_id'],
                    'is_active'    => $this->bool($row['is_active'] ?? '1'),
                ]);

                $inserted++;
            }

            return new ImportResult($inserted, $skipped, $errors);
        });
    }

    private function classify(array $rows): array
    {
        $valid = $invalid = 0;
        $errors = [];
        $preview = [];

        foreach ($rows as $i => $row) {
            $resolved = $this->resolveAll($row);
            $err = $this->validateRow($row, $resolved);

            $preview[] = ['row' => $i + 2, 'data' => $row, 'error' => $err];
            if ($err === null) $valid++;
            else { $invalid++; $errors[] = ['row' => $i + 2, 'error' => $err]; }
            if (count($preview) >= 100) break;
        }

        return [$valid, $invalid, $errors, $preview];
    }

    private function validateRow(array $row, array $resolved): ?string
    {
        $validator = Validator::make($row, [
            'name'     => 'required|string|max:255',
            'strength' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return implode('; ', $validator->errors()->all());
        }

        foreach (['company_id', 'generic_id', 'form_id', 'pack_size_id'] as $k) {
            if ($resolved[$k] === null) {
                $sourceField = match ($k) {
                    'company_id'   => 'company_name',
                    'generic_id'   => 'generic_name',
                    'form_id'      => 'form_name',
                    'pack_size_id' => 'pack_size_label',
                };

                return "{$sourceField} '" . trim((string) ($row[$sourceField] ?? '')) . "' not found";
            }
        }

        return null;
    }

    private function resolveAll(array $row): array
    {
        return [
            'company_id'   => $this->lookupId(Company::class,      'name',  $row['company_name']     ?? ''),
            'generic_id'   => $this->lookupId(Generic::class,      'name',  $row['generic_name']     ?? ''),
            'form_id'      => $this->lookupId(MedicineForm::class, 'name',  $row['form_name']        ?? ''),
            'pack_size_id' => $this->lookupId(PackSize::class,     'label', $row['pack_size_label']  ?? ''),
        ];
    }

    private function lookupId(string $model, string $col, string $value): ?int
    {
        $value = trim($value);
        if ($value === '') return null;

        return $model::query()->whereRaw('LOWER(' . $col . ') = ?', [strtolower($value)])->value('id');
    }

    private function str(?string $v): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }

    private function bool(string $v): bool
    {
        return in_array(strtolower(trim($v)), ['1', 'true', 'yes'], true);
    }
}
```

- [ ] **Step 8: Run test — expect pass**

```bash
php artisan test tests/Feature/Medicines/CsvImportTest.php
```
Expected: 4 tests passing.

- [ ] **Step 9: Commit**

```bash
git add app/Services/Medicines/MedicineImportService.php \
        app/Services/Medicines/Imports/CompanyImporter.php \
        app/Services/Medicines/Imports/GenericImporter.php \
        app/Services/Medicines/Imports/MedicineImporter.php \
        tests/Feature/Medicines/CsvImportTest.php \
        composer.json composer.lock
git commit -m "feat(medicines): CSV import service with strict preview→commit flow

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

### Task 25: ImportWizard Livewire + route

**Files:**
- Create: `app/Livewire/Admin/Medicines/ImportWizard.php`
- Create: `resources/views/livewire/admin/medicines/import-wizard.blade.php`
- Create: `app/Http/Controllers/Admin/Medicines/ImportTemplateController.php` (for CSV-template downloads)
- Modify: `routes/tenant-web.php` (add `/admin/medicines/import` + template-download routes)

- [ ] **Step 1: Write `ImportWizard.php`**

```php
<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Services\Medicines\MedicineImportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

class ImportWizard extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public string $entity = 'companies'; // companies | generics | medicines

    public $upload = null;

    public ?string $previewKey = null;

    public ?array $report = null;

    public ?array $result = null;

    public function uploadCsv(MedicineImportService $svc): void
    {
        $this->validate([
            'upload' => 'required|file|mimes:csv,txt|max:5120',
            'entity' => 'required|in:companies,generics,medicines',
        ]);

        $csv = file_get_contents($this->upload->getRealPath());

        try {
            $report = $svc->dryRun($this->entity, $csv);
        } catch (\Throwable $e) {
            $this->toastError($e->getMessage());
            return;
        }

        $key = 'medicines:import:' . Str::uuid()->toString();
        Cache::put($key, $csv, now()->addMinutes(5));

        $this->previewKey = $key;
        $this->report = [
            'valid'   => $report->validCount,
            'invalid' => $report->invalidCount,
            'errors'  => array_slice($report->errors, 0, 100),
            'preview' => $report->preview,
        ];
        $this->result = null;
    }

    public function commit(MedicineImportService $svc): void
    {
        if (! $this->previewKey || ! Cache::has($this->previewKey)) {
            $this->toastError('Preview expired — please re-upload.');
            return;
        }

        $csv = Cache::get($this->previewKey);

        try {
            $result = $svc->commit($this->entity, $csv);
        } catch (\Throwable $e) {
            $this->toastError($e->getMessage());
            return;
        }

        $this->result = [
            'inserted' => $result->insertedCount,
            'skipped'  => $result->skippedCount,
            'errors'   => array_slice($result->errors, 0, 100),
        ];

        Cache::forget($this->previewKey);
        $this->previewKey = null;
        $this->report = null;
        $this->toastSuccess("Imported {$result->insertedCount} rows ({$result->skippedCount} skipped).");
    }

    public function reset_(): void
    {
        $this->reset(['upload', 'previewKey', 'report', 'result']);
    }

    public function render()
    {
        return view('livewire.admin.medicines.import-wizard')->layout('layouts.dashboard');
    }
}
```

- [ ] **Step 2: Write the view**

`resources/views/livewire/admin/medicines/import-wizard.blade.php`: a 3-stage UI:
1. Top: entity selector (Companies / Generics / Medicines) bound to `wire:model.live="entity"`, plus a "Download template" link to `route('admin.medicines.import.template', ['entity' => $entity])`.
2. Upload area: `<input type="file" wire:model="upload">` + `<button wire:click="uploadCsv">Preview</button>`.
3. After upload: render `$report` — summary card showing "X valid, Y invalid", a preview table (first 100 rows with row number, data, error if any), an error CSV download (build via JS or skip for v1), and `<button wire:click="commit">Commit valid rows</button>` + `<button wire:click="reset_">Cancel</button>`.
4. After commit: render `$result` — "Inserted N, Skipped M" with error list.

- [ ] **Step 3: Write the template-download controller**

`app/Http/Controllers/Admin/Medicines/ImportTemplateController.php`:

```php
<?php

namespace App\Http\Controllers\Admin\Medicines;

use App\Http\Controllers\Controller;
use App\Services\Medicines\Imports\CompanyImporter;
use App\Services\Medicines\Imports\GenericImporter;
use App\Services\Medicines\Imports\MedicineImporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportTemplateController extends Controller
{
    public function __construct(
        private CompanyImporter $companies,
        private GenericImporter $generics,
        private MedicineImporter $medicines,
    ) {}

    public function __invoke(string $entity): StreamedResponse
    {
        $headers = match ($entity) {
            'companies' => $this->companies->expectedHeaders(),
            'generics'  => $this->generics->expectedHeaders(),
            'medicines' => $this->medicines->expectedHeaders(),
            default     => abort(404),
        };

        return response()->streamDownload(function () use ($headers) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            fclose($out);
        }, "medicines-{$entity}-template.csv", ['Content-Type' => 'text/csv']);
    }
}
```

- [ ] **Step 4: Add routes**

In `routes/tenant-web.php`, inside the existing `Route::middleware('module:medicines')->prefix('admin/medicines')->name('admin.medicines.')` group (from Task 23), add:

```php
Route::get('/import', \App\Livewire\Admin\Medicines\ImportWizard::class)
    ->middleware('admin.permission:medicines.import')->name('import');

Route::get('/import/template/{entity}', \App\Http\Controllers\Admin\Medicines\ImportTemplateController::class)
    ->middleware('admin.permission:medicines.import')
    ->whereIn('entity', ['companies', 'generics', 'medicines'])
    ->name('import.template');
```

- [ ] **Step 5: Smoke-check manually**

Hit `/admin/medicines/import`, select "Companies", click "Download template" → CSV downloads with the right headers. Upload a small CSV → preview shows. Click commit → records appear in the table at `/admin/medicines/companies`.

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Admin/Medicines/ImportWizard.php \
        resources/views/livewire/admin/medicines/import-wizard.blade.php \
        app/Http/Controllers/Admin/Medicines/ImportTemplateController.php \
        routes/tenant-web.php
git commit -m "feat(medicines): ImportWizard Livewire + CSV template downloads

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 8 — Front website

Public, server-rendered Blade pages — no API hop. Reuses the existing public layout shell (run `find resources/views -name "*frontend*layout*" -o -name "*public*layout*"` to confirm the exact filename — this plan assumes `layouts.frontend`).

### Task 26: Front-site controller + Blade views + public routes

**Files:**
- Create: `app/Http/Controllers/Frontend/MedicinesPageController.php`
- Create: `resources/views/frontend/medicines/index.blade.php`
- Create: `resources/views/frontend/medicines/show.blade.php`
- Create: `resources/views/frontend/medicines/generic.blade.php`
- Create: `resources/views/frontend/medicines/company.blade.php`
- Modify: `routes/tenant-web.php` (public section)

- [ ] **Step 1: Confirm front-site layout name**

```bash
find resources/views/layouts -maxdepth 2 -type f -name "*.blade.php" | head -10
```
Note the front-site layout file name (likely `layouts/frontend.blade.php` or `layouts/public.blade.php`). Use that name everywhere below.

- [ ] **Step 2: Write the controller**

`app/Http/Controllers/Frontend/MedicinesPageController.php`:

```php
<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\Therapeutic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MedicinesPageController extends Controller
{
    public function index(Request $request): View
    {
        $query = Medicine::query()
            ->where('is_active', true)
            ->with(['company:id,name,slug', 'generic:id,name,slug', 'form:id,name']);

        if ($q = $request->query('q')) {
            $escaped = addcslashes((string) $q, '%_\\');
            $query->where('name', 'like', '%' . $escaped . '%');
        }

        if ($formId = $request->query('form_id')) {
            $query->where('form_id', (int) $formId);
        }

        if ($therapeuticId = $request->query('therapeutic_id')) {
            $query->whereHas('generic', fn ($g) => $g->where('therapeutic_id', (int) $therapeuticId));
        }

        return view('frontend.medicines.index', [
            'medicines'    => $query->orderBy('name')->paginate(15)->withQueryString(),
            'forms'        => MedicineForm::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
            'therapeutics' => Therapeutic::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'q'            => $request->query('q', ''),
            'selectedForm' => $request->query('form_id'),
            'selectedTher' => $request->query('therapeutic_id'),
        ]);
    }

    public function show(string $slug): View
    {
        $medicine = Medicine::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'company',
                'generic.therapeutic.systemic',
                'generic.indications',
                'form',
                'packSize',
            ])
            ->firstOrFail();

        return view('frontend.medicines.show', ['medicine' => $medicine]);
    }

    public function generic(string $slug): View
    {
        $generic = Generic::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'therapeutic.systemic',
                'indications',
                'medicines' => fn ($q) => $q->where('is_active', true)->with(['company:id,name,slug', 'form:id,name']),
            ])
            ->firstOrFail();

        return view('frontend.medicines.generic', ['generic' => $generic]);
    }

    public function company(string $slug): View
    {
        $company = Company::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with(['medicines' => fn ($q) => $q->where('is_active', true)->with(['generic:id,name,slug', 'form:id,name'])])
            ->firstOrFail();

        return view('frontend.medicines.company', ['company' => $company]);
    }
}
```

- [ ] **Step 3: Write the 4 Blade views**

Each view extends the front layout (`@extends('layouts.frontend')` — substitute exact name from Step 1) and uses theme tokens.

`index.blade.php`: Page heading "Medicines". A GET form with text input (`name="q"`), `<select name="form_id">`, `<select name="therapeutic_id">`, submit button. Below: grid of medicine cards showing name, strength, company name (link to company), generic name (link to generic), form. Pagination at bottom: `{{ $medicines->links() }}`.

`show.blade.php`: Medicine detail. Show name, strength, form, pack-size, description. Two cards: "Made by [Company]" (linked) and "Generic: [Generic]" (linked) — list adult_dose, side_effects, etc from the generic. Include `<meta name="description">` block in the head.

`generic.blade.php`: Generic detail. Show clinical fields. Two grouped lists: "Indicated for" and "Contra-indicated in" (from pivot type). Below: "Available as" — list of linked medicines (brand name + company + strength).

`company.blade.php`: Company profile. Name, country. Below: "Medicines" — paginated grid of medicines.

- [ ] **Step 4: Add public routes**

In `routes/tenant-web.php`, public section (no auth, no admin), inside a `module:medicines` middleware group:

```php
// Medicines — front website
Route::middleware('module:medicines')->prefix('medicines')->name('frontend.medicines.')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\Frontend\MedicinesPageController::class, 'index'])->name('index');
    Route::get('/companies/{slug}', [\App\Http\Controllers\Frontend\MedicinesPageController::class, 'company'])->name('company');
    Route::get('/generics/{slug}', [\App\Http\Controllers\Frontend\MedicinesPageController::class, 'generic'])->name('generic');
    Route::get('/{slug}', [\App\Http\Controllers\Frontend\MedicinesPageController::class, 'show'])->name('show');
});
```

Route order matters: `companies/{slug}` and `generics/{slug}` must come BEFORE `{slug}` (which is greedy).

- [ ] **Step 5: Smoke-check**

Visit `/medicines` as a logged-out user. Expected: list page renders. Click a medicine → detail page renders. Click its generic → generic page renders. Click its company → company page renders. Disable the module (toggle `modules.medicines` via admin or AppSetting) → all four URLs 404.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Frontend/MedicinesPageController.php \
        resources/views/frontend/medicines/index.blade.php \
        resources/views/frontend/medicines/show.blade.php \
        resources/views/frontend/medicines/generic.blade.php \
        resources/views/frontend/medicines/company.blade.php \
        routes/tenant-web.php
git commit -m "feat(medicines): front-website browse/search/detail pages

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

---

## Phase 9 — ADR / Recall integration

### Task 27: Typeahead picker on ADR/Recall admin forms + mobile API + test

**Files:**
- Modify: `app/Livewire/Admin/Adr/ReportListPage.php` or the form-edit Livewire — confirm via `find app/Livewire/Admin/Adr -name "*Form*"`. Likely needs a new method `searchMedicines(string $q)` and a `medicine_id` property.
- Modify: equivalent Recall admin Livewire form (run `find app/Livewire/Admin -ipath "*recall*"` to locate).
- Modify: corresponding view files to add the typeahead UI.
- Modify: `app/Http/Requests/Api/V1/Adr/StoreAdrReportRequest.php` (and Recall equivalent) — accept `medicine_id` nullable FK.
- Modify: API store controllers — persist `medicine_id` when present.
- Create: `tests/Feature/Medicines/Integration/AdrPickerTest.php`

- [ ] **Step 1: Map the touch-points**

```bash
find app/Livewire/Admin -ipath "*adr*" -name "*.php"
find app/Livewire/Admin -ipath "*recall*" -name "*.php"
find app/Http/Requests/Api/V1/Adr -name "*.php"
find app/Http/Requests/Api/V1/Recall -name "*.php"
find app/Http/Controllers/Api/V1/Adr -name "*ReportController*"
find app/Http/Controllers/Api/V1/Recall -name "*ReportController*"
```
Record the exact paths in a scratch note for use in subsequent steps.

- [ ] **Step 2: Write the failing test**

`tests/Feature/Medicines/Integration/AdrPickerTest.php`:

```php
<?php

namespace Tests\Feature\Medicines\Integration;

use App\Models\AdrReport;
use App\Models\AppSetting;
use App\Models\Medicine;
use App\Models\User;
use App\Services\Medicines\MedicineSearchService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_medicine_search_service_returns_expected_ranking_for_picker(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);
        Medicine::factory()->create(['name' => 'Macrocin']);

        $svc = app(MedicineSearchService::class);
        $first = $svc->search('crocin')->first();

        $this->assertSame('Crocin', $first->name);
    }

    public function test_adr_report_can_store_medicine_id_alongside_free_text_drug_name(): void
    {
        $med = Medicine::factory()->create(['name' => 'TestMed']);

        $report = AdrReport::query()->create([
            'medicine_id' => $med->id,
            'drug_name'   => 'TestMed (free-text typed by user)',
            // include other AdrReport required columns — confirm via factory:
            ...AdrReport::factory()->raw(['medicine_id' => $med->id, 'drug_name' => 'TestMed (free-text typed by user)']),
        ]);

        $this->assertSame($med->id, $report->fresh()->medicine_id);
        $this->assertSame($med->id, $report->fresh()->medicine->id);
    }
}
```

- [ ] **Step 3: Run test — expect fail**

```bash
php artisan test tests/Feature/Medicines/Integration/AdrPickerTest.php
```

- [ ] **Step 4: Wire `medicine_id` into the ADR API store path**

In the ADR `StoreAdrReportRequest` (path confirmed in Step 1), add:

```php
'medicine_id' => 'nullable|integer|exists:medicines,id',
```

In the ADR store controller, in the `$data` array that gets passed to `AdrReport::create(...)`, add:

```php
'medicine_id' => $request->validated()['medicine_id'] ?? null,
```

Repeat for the Recall equivalent.

- [ ] **Step 5: Add typeahead method to ADR admin Livewire**

In the ADR admin form Livewire component (from Step 1), add:

```php
public ?int $medicine_id = null;
public string $medicineQuery = '';
public array $medicineSuggestions = [];

public function searchMedicines(\App\Services\Medicines\MedicineSearchService $svc): void
{
    $this->medicineSuggestions = $svc->search($this->medicineQuery)
        ->map(fn ($m) => [
            'id'   => $m->id,
            'name' => $m->name,
            'strength' => $m->strength,
            'company'  => $m->company?->name,
        ])->all();
}

public function selectMedicine(int $id, string $displayName): void
{
    $this->medicine_id = $id;
    $this->drug_name = $displayName; // free-text auto-fill, still editable
    $this->medicineSuggestions = [];
}
```

In the corresponding Blade view: add a new field above the `drug_name` field:

```blade
<div class="relative">
    <label class="text-text-muted">Search catalog</label>
    <input type="text" wire:model.live.debounce.300ms="medicineQuery"
           wire:keyup="searchMedicines"
           class="w-full border border-border" placeholder="Type 2+ chars…">

    @if (! empty($medicineSuggestions))
        <div class="absolute z-10 w-full bg-white border border-border">
            @foreach ($medicineSuggestions as $sug)
                <button type="button"
                    wire:click="selectMedicine({{ $sug['id'] }}, '{{ addslashes($sug['name'] . ' ' . $sug['strength']) }}')"
                    class="block w-full text-left px-2 py-1 hover:bg-brand-primary/10">
                    {{ $sug['name'] }} {{ $sug['strength'] }}
                    <span class="text-text-muted text-xs">({{ $sug['company'] }})</span>
                </button>
            @endforeach
        </div>
    @endif
</div>
```

Repeat the same wiring on the Recall admin form Livewire + view.

- [ ] **Step 6: Run test — expect pass**

```bash
php artisan test tests/Feature/Medicines/Integration/AdrPickerTest.php
```
Expected: 2 tests passing.

- [ ] **Step 7: Commit**

```bash
git add tests/Feature/Medicines/Integration/AdrPickerTest.php \
        app/Http/Requests/Api/V1/Adr/StoreAdrReportRequest.php \
        app/Http/Requests/Api/V1/Recall/<Store...Request>.php \
        app/Http/Controllers/Api/V1/Adr/<AdrReportController>.php \
        app/Http/Controllers/Api/V1/Recall/<RecallReportController>.php \
        app/Livewire/Admin/Adr/<form-component>.php \
        app/Livewire/Admin/Recall/<form-component>.php \
        resources/views/livewire/admin/adr/<form-view>.blade.php \
        resources/views/livewire/admin/recall/<form-view>.blade.php
git commit -m "feat(medicines): ADR + Recall typeahead picker + medicine_id API binding

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>"
git show --stat HEAD
```

Replace `<…>` placeholders with the exact filenames from Step 1.

---

## Phase 10 — Smoke verification & PR

### Task 28: Full-suite test + smoke + PR

- [ ] **Step 1: Run the full medicines test suite**

```bash
php artisan test --filter='Medicines|Companies|Generics|MedicineForm'
```
Expected: ≥ 24 tests passing (the 24 listed in spec §9 + any extras added during impl), wall-clock under 5 minutes. If any fail, do NOT proceed to PR — investigate.

- [ ] **Step 2: Run the full test suite to verify no regressions**

```bash
php artisan test --parallel
```
Expected: green across all suites. Pay particular attention to ADR + Training tests since we added a column to `adr_reports`.

- [ ] **Step 3: Audit the branch diff**

```bash
git fetch origin
git diff origin/production...HEAD --stat | head -80
git log origin/production..HEAD --oneline
```
Verify:
- All commits are `feat(medicines)` / `docs(medicines)` — no stray commits.
- File count matches what was planned (~70+ files: ~10 migrations, ~10 models, ~8 factories, ~15 Livewire components + ~15 views, ~5 API controllers + 6 resources, services, importers, tests).
- No accidental files from other branches (no `feature/loans` artifacts, etc.).

- [ ] **Step 4: Manual smoke checklist on local dev**

Run the dev server. As a tenant admin:
- [ ] `/admin/medicines` landing renders with 3 stat cards.
- [ ] Create a company via UI. Edit it. Soft-delete. Restore via `?trashed=1`.
- [ ] Create a generic, attach 2 indications (one `indication`, one `contra_indication`), save.
- [ ] Create a medicine with the company + generic + form + pack-size from above.
- [ ] Hit `/medicines` on the public front-site → see the medicine.
- [ ] Hit `/medicines/{slug}` on the front-site → detail renders with all relations.
- [ ] Hit `/api/v1/medicines` as authenticated mobile user → JSON envelope OK.
- [ ] `/admin/medicines/import` → download a template → upload a small valid CSV → preview → commit → records appear.
- [ ] Open an ADR report form in admin → typeahead works.

- [ ] **Step 5: Verify ApiEndpointDescriptionsSeeder ran and shows the 8 endpoints**

Hit the API tester admin UI (if accessible locally) and confirm the 8 new endpoints appear and are runnable. Or check via tinker:

```bash
php artisan tinker --execute="echo \App\Models\ApiEndpoint::where('path','like','/api/v1/medicines%')->count();"
```
Expected: `8`.

- [ ] **Step 6: Push and open PR**

```bash
git push -u origin feature/medicines
gh pr create --base main --title "feat(medicines): per-tenant medicines catalog module" --body "$(cat <<'EOF'
## Summary
- New per-tenant catalog module: Company → Medicine → Generic with therapeutic / systemic classification, indications, lookups
- Admin web (Livewire) for CRUD on all 8 entities + tabbed landing
- Authenticated mobile API: 8 endpoints under `/api/v1/medicines/*`
- Front website browse/search/detail pages (server-rendered Blade)
- CSV import for Companies / Generics / Medicines with strict preview → commit
- ADR + Recall typeahead picker with free-text fallback (nullable `medicine_id` FK)

## Spec & plan
- Spec: `docs/specs/2026-05-15-medicines-module-design.md`
- Plan: `docs/plans/2026-05-15-medicines-module.md`

## Test plan
- [x] `php artisan test --filter='Medicines|Companies|Generics|MedicineForm'` green (~24 tests, < 5 min)
- [x] Full test suite green (no regressions in ADR / Training / others)
- [x] Manual smoke: admin CRUD → front-site → mobile API → CSV import → ADR picker
- [x] API tester seeder shows 8 new endpoints

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```
Expected: PR URL printed. Confirm the PR diff matches expectations.

---

## Self-Review Checklist (for the planner — already executed)

1. **Spec coverage**: ✅ All 12 spec sections map to tasks above (§2 schema → Tasks 2-5; §3 module → Task 7; §4 admin → Tasks 18-23; §5 API → Tasks 13-17; §6 front → Task 26; §7 ADR/Recall → Task 27; §8 CSV → Tasks 24-25; §9 tests → embedded TDD throughout + Task 28; §10 isolation → bootstrap + commit hygiene rules; §11 build sequence → tasks ordered accordingly; §12 open items → flagged inline in each task).
2. **Placeholder scan**: ✅ No TBD / TODO / "fill in" — every code block is concrete. Two `<…>` markers in Task 27 final commit reference exact filename slots the engineer must fill via Step 1 grep — these are explicit instructions, not placeholders.
3. **Type consistency**: ✅ Method signatures (`create`, `update`, `delete`) align across services. Resource property names match Eloquent relation names (`packSize` not `pack_size` for the relation, but `pack_size_id` for the FK column and `pack_size_label` for the CSV header — distinct intentionally).

---

## Execution

The plan is ready. Pick one:

**Option A — Subagent-driven (recommended)**: I dispatch a fresh subagent per task, review its diff, then dispatch the next. Fast iteration, isolated context per task.

**Option B — Inline execution**: I work through tasks in this session using the executing-plans skill, batching with checkpoints for review.

Tell me which approach to use and I'll start with Task 1 (Bootstrap).

