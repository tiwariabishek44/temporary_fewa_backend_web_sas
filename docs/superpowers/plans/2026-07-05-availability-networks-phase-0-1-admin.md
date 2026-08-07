# Availability Networks — Phase 0 (Scaffold) + Phase 1 (Admin) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship the generic `availability_networks` module scaffold and its admin so an admin can install the module, then create / duplicate / publish "Networks" and define each network's availability-form fields — all TDD, behind the existing module gate.

**Architecture:** A tenant module cloned structurally from Remittance (manifest entry → `ModuleStateService::setInstalled` → auto-discovered install listeners seed permissions + one demo network). Four per-tenant tables (`availability_networks`, `availability_network_fields`, `availability_submissions`, `availability_audit_logs`). A `BusinessSource` resolver decouples the module from whichever business directory a network draws from (`business_listings` today, `ncda_business_listings` after the NCDA fork merges). Phase 1 adds Livewire admin (networks list, meta form, duplicate, field builder) following the `RemittanceFieldsPage` convention. Submission workflow, public map, mobile, and reports are **later phases with their own plans** — this plan stops at "admin can define networks & fields".

**Tech Stack:** Laravel 12, Livewire 3, PHPUnit (`php artisan test`), MySQL (per-tenant DB via `stancl/tenancy`), Tailwind/Blade admin under `layouts.dashboard`.

**Design spec:** `docs/superpowers/specs/2026-07-05-availability-networks-design.md` (read §4 data model, §5 resolver, §6 wiring, §7 admin before starting).

## Global Constraints

- **Module key:** `availability_networks`. **Permissions:** `availability.view`, `availability.manage`, `availability.moderate` (moderate is seeded now, used in Phase 2). NCDA-facing label copy: "Medicine Availability Locator" (lives in `lang/*/availability.php`, not hardcoded).
- **All new tables are tenant-scoped** → migrations go in `database/migrations/tenant/`, timestamped `2026_07_05_1000NN_*`. No `tenant_id` column (DB-per-tenant isolation). Use the anonymous-class `return new class extends Migration` style.
- **Test harness (mandatory pattern, copy exactly):** class extends `Tests\TestCase`; `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;` + `use RefreshDatabase;`; in `setUp()` call `parent::setUp();` then `Event::fake([\Stancl\Tenancy\Events\TenantCreated::class, \Stancl\Tenancy\Events\TenantDeleted::class]);`. Admin auth helper: create `AdminUser::factory()->create()`, grant a `Permission` via `->permissions()->syncWithoutDetaching([$id])`, then `session()->start(); $this->actingAs($admin, 'admin');`. Livewire: `Livewire::test(Component::class)->set(...)->call(...)->assertHasNoErrors()`.
- **Run tests:** `php artisan test --filter=<TestClassName>` (there is no `vendor/bin/phpunit` script). Full suite: `composer test`.
- **Livewire admin convention (copy exactly):** namespace `App\Livewire\Admin\Availability`; `use App\Livewire\Concerns\InteractsWithToasts;` (+ `Livewire\WithPagination` for lists); `mount(): void` guards `if (! PermissionHelper::adminCan(auth('admin')->user(), '<perm>')) { abort(403); }`; **every** mutating action re-checks the permission and `abort(403)` again; `render(): View` returns `view('livewire.admin.availability.<view>', [...])->layout('layouts.dashboard');` (fluent `->layout()`, not the attribute).
- **Listeners are auto-discovered** — drop a class in `app/Listeners` with `handle(ModuleStateChanged $event): void`; no registration edit. Guard every handler with `if ($event->moduleKey !== 'availability_networks' || ! $event->isInstalled) { return; }` then `$event->tenant->run(...)`.
- **Commit after every task** with a branch guard (we are on `feature/availability-networks`): stage explicit paths only, never `git add -A`/`.`.
- **Business status semantics:** in both `business_listings` and `ncda_business_listings`, an "approved/listed" business has `status = 'active'`.

---

## File Structure

**Phase 0 (scaffold)**
- Modify `config/modules.php` — add the `availability_networks` manifest entry.
- Create `database/migrations/tenant/2026_07_05_100010_create_availability_networks_table.php`
- Create `database/migrations/tenant/2026_07_05_100020_create_availability_network_fields_table.php`
- Create `database/migrations/tenant/2026_07_05_100030_create_availability_submissions_table.php`
- Create `database/migrations/tenant/2026_07_05_100040_create_availability_audit_logs_table.php`
- Create `app/Models/AvailabilityNetwork.php`, `AvailabilityNetworkField.php`, `AvailabilitySubmission.php`, `AvailabilityAuditLog.php`
- Create `database/factories/AvailabilityNetworkFactory.php`, `AvailabilityNetworkFieldFactory.php`, `AvailabilitySubmissionFactory.php`
- Create `app/Support/Availability/BusinessRef.php` (DTO), `BusinessSource.php` (interface), `GenericBusinessSource.php`, `NcdaBusinessSource.php`, `BusinessSourceResolver.php`
- Create `database/seeders/AvailabilityPermissionsSeeder.php`
- Create `app/Listeners/SeedAvailabilityPermissionsOnInstall.php`
- Create `app/Services/Availability/AvailabilitySeeder.php` (demo network) + `app/Listeners/SeedAvailabilityDefaultsOnInstall.php`
- Modify `deploy/deploy.sh` — add the per-tenant permission re-seed block.

**Phase 1 (admin)**
- Create `app/Livewire/Admin/Availability/AvailabilityNetworksPage.php` + view `resources/views/livewire/admin/availability/availability-networks-page.blade.php`
- Create `app/Livewire/Admin/Availability/AvailabilityNetworkForm.php` + view `.../availability-network-form.blade.php`
- Create `app/Livewire/Admin/Availability/AvailabilityFieldsPage.php` + view `.../availability-fields-page.blade.php`
- Modify `routes/tenant-web.php` — admin route group.
- Modify `app/Support/Navigation/AdminNavBuilder.php` — sidebar group.
- Create `resources/views/components/nav-admin-availability.blade.php` (sidebar icon).
- Create `lang/en/availability.php`, `lang/ne/availability.php`.

---

## PHASE 0 — SCAFFOLD

### Task 1: Module manifest entry

**Files:**
- Modify: `config/modules.php` (add entry after the `remittance` block, ~line 525)
- Test: `tests/Feature/Availability/AvailabilityModuleRegistrationTest.php`

**Interfaces:**
- Produces: manifest key `availability_networks` readable via `ModuleRegistry::get('availability_networks')` with `->permissions = ['availability.view','availability.manage','availability.moderate']`, `->version = '1.0'`, `->requires = []`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class AvailabilityModuleRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
    }

    public function test_module_is_registered_with_expected_shape(): void
    {
        $module = ModuleRegistry::get('availability_networks');

        $this->assertNotNull($module, 'availability_networks must be in config/modules.php');
        $this->assertSame('Content', $module->category);
        $this->assertFalse($module->defaultInstall);
        $this->assertNull($module->planCapability);
        $this->assertEqualsCanonicalizing(
            ['availability.view', 'availability.manage', 'availability.moderate'],
            $module->permissions,
        );
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityModuleRegistrationTest`
Expected: FAIL — `assertNotNull` fails (module null).

> If any property name above (`defaultInstall`, `planCapability`, `permissions`) does not exist on `App\Support\Modules\Module`, open `app/Support/Modules/Module.php` and use the actual accessor names; adjust the test to match before proceeding.

- [ ] **Step 3: Add the manifest entry**

In `config/modules.php`, immediately after the closing `],` of the `'remittance' => [...]` entry, add:

```php
    'availability_networks' => [
        'name' => 'Availability Networks',
        'description' => 'Duplicatable networks where approved businesses self-report item availability, shown on a per-district Nepal map. NCDA label: Medicine Availability Locator.',
        'icon' => 'map-pin',
        'color' => 'teal',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'availability.view',
            'availability.manage',
            'availability.moderate',
        ],
        'routes' => [
            'admin_prefix' => 'admin/availability',
        ],
        'version' => '1.0',
    ],
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityModuleRegistrationTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add config/modules.php tests/Feature/Availability/AvailabilityModuleRegistrationTest.php
git commit -m "feat(availability): register availability_networks module manifest"
```

---

### Task 2: Migrations (4 tenant tables)

**Files:**
- Create: `database/migrations/tenant/2026_07_05_100010_create_availability_networks_table.php`
- Create: `database/migrations/tenant/2026_07_05_100020_create_availability_network_fields_table.php`
- Create: `database/migrations/tenant/2026_07_05_100030_create_availability_submissions_table.php`
- Create: `database/migrations/tenant/2026_07_05_100040_create_availability_audit_logs_table.php`
- Test: `tests/Feature/Availability/AvailabilitySchemaTest.php`

**Interfaces:**
- Produces: tables `availability_networks` (cols per §4.1), `availability_network_fields` (unique `network_id,key`), `availability_submissions` (unique `network_id,business_source,business_id`), `availability_audit_logs`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilitySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_availability_tables_exist_with_key_columns(): void
    {
        $this->assertTrue(Schema::hasTable('availability_networks'));
        $this->assertTrue(Schema::hasColumns('availability_networks', [
            'slug', 'title_en', 'title_ne', 'description_en', 'status',
            'business_source', 'banner_file_id', 'settings', 'created_by', 'deleted_at',
        ]));

        $this->assertTrue(Schema::hasTable('availability_network_fields'));
        $this->assertTrue(Schema::hasColumns('availability_network_fields', [
            'network_id', 'key', 'type', 'label_en', 'options_json',
            'validation_json', 'settings_json', 'conditional_json', 'is_required', 'sort_order',
        ]));

        $this->assertTrue(Schema::hasTable('availability_submissions'));
        $this->assertTrue(Schema::hasColumns('availability_submissions', [
            'network_id', 'business_source', 'business_id', 'user_id', 'business_name',
            'province_id', 'district_id', 'local_level_id', 'is_available', 'custom_fields',
            'pending', 'status', 'is_published', 'submitted_at', 'approved_at', 'reject_reason',
        ]));

        $this->assertTrue(Schema::hasTable('availability_audit_logs'));
        $this->assertTrue(Schema::hasColumns('availability_audit_logs', [
            'network_id', 'submission_id', 'actor_type', 'actor_id', 'action', 'meta',
        ]));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilitySchemaTest`
Expected: FAIL — first `assertTrue(hasTable(...))` false.

- [ ] **Step 3: Write the four migrations**

`2026_07_05_100010_create_availability_networks_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_networks', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 180)->unique();
            $table->string('title_en', 160);
            $table->string('title_ne', 160)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            // draft = never public; published = live; closed = taken down (both non-published 404 publicly)
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft')->index();
            // which business-directory adapter this network draws from (see BusinessSourceResolver)
            $table->string('business_source', 64)->default('business_listings');
            $table->unsignedBigInteger('banner_file_id')->nullable();
            $table->json('settings')->nullable(); // {color_scale, mode: counts|binary, show_not_available}
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_networks');
    }
};
```

`2026_07_05_100020_create_availability_network_fields_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_network_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained('availability_networks')->cascadeOnDelete();
            $table->string('key', 64); // snake_case, unique within a network
            $table->string('type', 20); // FieldType vocabulary (text, textarea, number, select, ...)
            $table->string('label_en', 160);
            $table->string('label_ne', 160)->nullable();
            $table->string('placeholder_en', 160)->nullable();
            $table->string('placeholder_ne', 160)->nullable();
            $table->string('help_en', 255)->nullable();
            $table->string('help_ne', 255)->nullable();
            $table->json('options_json')->nullable();      // [{value,label_en,label_ne}]
            $table->json('validation_json')->nullable();   // {min,max,regex}
            $table->json('settings_json')->nullable();      // file accept/max, date allowed calendars
            $table->json('conditional_json')->nullable();   // {source_key,operator,value}; null = always visible
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->unique(['network_id', 'key'], 'availability_field_network_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_network_fields');
    }
};
```

`2026_07_05_100030_create_availability_submissions_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained('availability_networks')->cascadeOnDelete();
            $table->string('business_source', 64);
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('user_id')->nullable(); // business owner who submitted
            $table->string('business_name', 180);              // denormalized snapshot
            $table->unsignedBigInteger('province_id')->nullable();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->unsignedBigInteger('local_level_id')->nullable();
            $table->boolean('is_available')->nullable();        // PUBLISHED value; null until first approval
            $table->json('custom_fields')->nullable();          // PUBLISHED custom field values
            $table->json('pending')->nullable();                // {is_available, custom_fields} awaiting approval
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->boolean('is_published')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['network_id', 'business_source', 'business_id'], 'availability_sub_network_biz_unique');
            $table->index(['network_id', 'is_published', 'is_available', 'district_id'], 'availability_sub_map_idx');
            $table->index(['network_id', 'status'], 'availability_sub_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_submissions');
    }
};
```

`2026_07_05_100040_create_availability_audit_logs_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('network_id')->nullable()->index();
            $table->unsignedBigInteger('submission_id')->nullable()->index();
            $table->string('actor_type', 20)->default('system'); // member|admin|system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 30); // submit|edit|approve|reject|unpublish
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_audit_logs');
    }
};
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilitySchemaTest`
Expected: PASS.
(If the process cached a prior migrated state, run `php artisan test --filter=AvailabilitySchemaTest` in a fresh process — `RefreshDatabaseState::$migrated` re-runs `migrate:fresh` per process.)

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add database/migrations/tenant/2026_07_05_1000*_availability_*.php tests/Feature/Availability/AvailabilitySchemaTest.php
git commit -m "feat(availability): create networks, fields, submissions, audit_logs tables"
```

---

### Task 3: Models + factories

**Files:**
- Create: `app/Models/AvailabilityNetwork.php`, `app/Models/AvailabilityNetworkField.php`, `app/Models/AvailabilitySubmission.php`, `app/Models/AvailabilityAuditLog.php`
- Create: `database/factories/AvailabilityNetworkFactory.php`, `AvailabilityNetworkFieldFactory.php`, `AvailabilitySubmissionFactory.php`
- Test: `tests/Feature/Availability/AvailabilityModelTest.php`

**Interfaces:**
- Produces:
  - `AvailabilityNetwork` — `getRouteKeyName(): 'slug'`; `fields(): HasMany`; `submissions(): HasMany`; casts `settings`→array, `status` stays string; consts `STATUSES = ['draft','published','closed']`; static `uniqueSlug(string $base, ?int $ignoreId = null): string`.
  - `AvailabilityNetworkField` — `network(): BelongsTo`; casts `options_json/validation_json/settings_json/conditional_json`→array, `is_required`→bool, `sort_order`→int; const `TYPES` = FieldType list.
  - `AvailabilitySubmission` — `network(): BelongsTo`; casts `custom_fields`/`pending`→`JsonArrayPreserveFloat`, `is_available`/`is_published`→bool, `*_at`→datetime.
  - Factories return valid rows for the above.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_network_uses_slug_route_key_and_has_fields_relation(): void
    {
        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine']);
        AvailabilityNetworkField::factory()->count(2)->create(['network_id' => $network->id]);

        $this->assertSame('slug', (new AvailabilityNetwork)->getRouteKeyName());
        $this->assertCount(2, $network->fresh()->fields);
    }

    public function test_unique_slug_appends_incrementing_suffix(): void
    {
        AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine']);

        $this->assertSame('rabies-vaccine-2', AvailabilityNetwork::uniqueSlug('Rabies Vaccine'));
    }

    public function test_submission_json_casts_round_trip(): void
    {
        $network = AvailabilityNetwork::factory()->create();
        $sub = AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
            'is_available' => true,
        ]);

        $fresh = $sub->fresh();
        $this->assertSame('Two vials', $fresh->custom_fields['stock_note_en']);
        $this->assertTrue($fresh->is_available);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityModelTest`
Expected: FAIL — `Class "App\Models\AvailabilityNetwork" not found`.

- [ ] **Step 3: Write the models + factories**

`app/Models/AvailabilityNetwork.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AvailabilityNetwork extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUSES = ['draft', 'published', 'closed'];

    protected $guarded = ['id'];

    protected $casts = [
        'settings' => 'array',
        'banner_file_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function fields(): HasMany
    {
        return $this->hasMany(AvailabilityNetworkField::class, 'network_id')->orderBy('sort_order');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AvailabilitySubmission::class, 'network_id');
    }

    public function title(string $locale): string
    {
        return $locale === 'ne' ? ($this->title_ne ?: $this->title_en) : $this->title_en;
    }

    /** Slug helper mirroring FormBuilder::uniqueSlug — Str::slug + incrementing -N, checks soft-deleted rows. */
    public static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base) ?: 'network';
        $candidate = $slug;
        $n = 1;

        while (static::withTrashed()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $n++;
            $candidate = "{$slug}-{$n}";
        }

        return $candidate;
    }
}
```

`app/Models/AvailabilityNetworkField.php`:

```php
<?php

namespace App\Models;

use App\Support\Forms\FieldType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilityNetworkField extends Model
{
    use HasFactory;

    public const TYPES = FieldType::ALL;

    protected $guarded = ['id'];

    protected $casts = [
        'options_json' => 'array',
        'validation_json' => 'array',
        'settings_json' => 'array',
        'conditional_json' => 'array',
        'is_required' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function network(): BelongsTo
    {
        return $this->belongsTo(AvailabilityNetwork::class, 'network_id');
    }

    public function label(string $locale): string
    {
        return $locale === 'ne' ? ($this->label_ne ?: $this->label_en) : $this->label_en;
    }
}
```

> If `App\Support\Forms\FieldType::ALL` does not exist under that exact name, open `app/Support/Forms/FieldType.php` and use the actual constant (recon confirms `FieldType::ALL`). Do not invent one.

`app/Models/AvailabilitySubmission.php`:

```php
<?php

namespace App\Models;

use App\Casts\JsonArrayPreserveFloat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilitySubmission extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'custom_fields' => JsonArrayPreserveFloat::class,
        'pending' => JsonArrayPreserveFloat::class,
        'is_available' => 'boolean',
        'is_published' => 'boolean',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function network(): BelongsTo
    {
        return $this->belongsTo(AvailabilityNetwork::class, 'network_id');
    }
}
```

`app/Models/AvailabilityAuditLog.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AvailabilityAuditLog extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
    ];
}
```

`database/factories/AvailabilityNetworkFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\AvailabilityNetwork;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AvailabilityNetworkFactory extends Factory
{
    protected $model = AvailabilityNetwork::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->words(2, true);

        return [
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numberBetween(1, 99999),
            'title_en' => ucfirst($title).' Network',
            'title_ne' => null,
            'description_en' => $this->faker->sentence(),
            'status' => 'draft',
            'business_source' => 'business_listings',
            'settings' => null,
            'created_by' => null,
        ];
    }
}
```

`database/factories/AvailabilityNetworkFieldFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\AvailabilityNetworkField;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AvailabilityNetworkFieldFactory extends Factory
{
    protected $model = AvailabilityNetworkField::class;

    public function definition(): array
    {
        $label = $this->faker->unique()->words(2, true);

        return [
            'key' => Str::slug($label, '_'),
            'type' => 'text',
            'label_en' => ucfirst($label),
            'is_required' => false,
            'sort_order' => 10,
        ];
    }
}
```

`database/factories/AvailabilitySubmissionFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\AvailabilitySubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

class AvailabilitySubmissionFactory extends Factory
{
    protected $model = AvailabilitySubmission::class;

    public function definition(): array
    {
        return [
            'business_source' => 'business_listings',
            'business_id' => $this->faker->unique()->numberBetween(1, 99999),
            'user_id' => null,
            'business_name' => $this->faker->company(),
            'district_id' => null,
            'is_available' => null,
            'custom_fields' => null,
            'pending' => null,
            'status' => 'pending',
            'is_published' => false,
        ];
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityModelTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Models/AvailabilityNetwork.php app/Models/AvailabilityNetworkField.php app/Models/AvailabilitySubmission.php app/Models/AvailabilityAuditLog.php database/factories/AvailabilityNetwork*Factory.php database/factories/AvailabilitySubmissionFactory.php tests/Feature/Availability/AvailabilityModelTest.php
git commit -m "feat(availability): models + factories with slug helper and JSON casts"
```

---

### Task 4: Business-source resolver

**Files:**
- Create: `app/Support/Availability/BusinessRef.php`, `BusinessSource.php`, `GenericBusinessSource.php`, `NcdaBusinessSource.php`, `BusinessSourceResolver.php`
- Test: `tests/Feature/Availability/BusinessSourceResolverTest.php`

**Interfaces:**
- Produces:
  - `BusinessRef` — readonly DTO: `int $id, string $name, ?int $userId, ?int $provinceId, ?int $districtId, ?int $localLevelId, ?float $gpsLat, ?float $gpsLng, string $status`; method `isApproved(): bool` (`status === 'active'`).
  - `BusinessSource` interface — `key(): string`, `tableExists(): bool`, `find(int $id): ?BusinessRef`, `forUser(int $userId): ?BusinessRef` (returns the user's `active` listing).
  - `BusinessSourceResolver::for(string $key): BusinessSource` — `ncda_business_listings` → `NcdaBusinessSource`, anything else → `GenericBusinessSource`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use App\Support\Availability\BusinessSourceResolver;
use App\Support\Availability\GenericBusinessSource;
use App\Support\Availability\NcdaBusinessSource;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BusinessSourceResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolver_maps_keys_to_adapters(): void
    {
        $resolver = new BusinessSourceResolver;
        $this->assertInstanceOf(NcdaBusinessSource::class, $resolver->for('ncda_business_listings'));
        $this->assertInstanceOf(GenericBusinessSource::class, $resolver->for('business_listings'));
        $this->assertInstanceOf(GenericBusinessSource::class, $resolver->for('anything_else'));
    }

    public function test_generic_source_finds_active_listing_and_maps_fields(): void
    {
        // business_listings is a tenant migration, so it exists in the test DB.
        $id = DB::table('business_listings')->insertGetId([
            'user_id' => 42,
            'business_name' => 'City Pharmacy',
            'slug' => 'city-pharmacy',
            'district_id' => 7,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $source = new GenericBusinessSource;
        $this->assertTrue($source->tableExists());

        $ref = $source->find($id);
        $this->assertNotNull($ref);
        $this->assertSame('City Pharmacy', $ref->name);
        $this->assertSame(7, $ref->districtId);
        $this->assertSame(42, $ref->userId);
        $this->assertTrue($ref->isApproved());

        $byUser = $source->forUser(42);
        $this->assertNotNull($byUser);
        $this->assertSame($id, $byUser->id);
    }

    public function test_ncda_source_degrades_when_table_absent(): void
    {
        $source = new NcdaBusinessSource;
        // On main the ncda_business_listings table does not exist yet (fork unmerged).
        if (! $source->tableExists()) {
            $this->assertNull($source->find(1));
            $this->assertNull($source->forUser(1));
        } else {
            $this->assertTrue(true); // fork merged; nothing to assert here
        }
    }
}
```

> The `business_listings` insert lists only the columns the recon confirmed exist (`user_id`, `business_name`, `slug`, `district_id`, `status`, timestamps). If `php artisan test` reports a missing/NOT-NULL column, open `database/migrations/tenant/2026_04_30_120000_create_business_listings_table.php` and add the minimal required columns to the insert — do not change the adapter.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=BusinessSourceResolverTest`
Expected: FAIL — resolver/adapters not found.

- [ ] **Step 3: Write the DTO, interface, adapters, resolver**

`app/Support/Availability/BusinessRef.php`:

```php
<?php

namespace App\Support\Availability;

final class BusinessRef
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?int $userId,
        public readonly ?int $provinceId,
        public readonly ?int $districtId,
        public readonly ?int $localLevelId,
        public readonly ?float $gpsLat,
        public readonly ?float $gpsLng,
        public readonly string $status,
    ) {}

    public function isApproved(): bool
    {
        return $this->status === 'active';
    }
}
```

`app/Support/Availability/BusinessSource.php`:

```php
<?php

namespace App\Support\Availability;

interface BusinessSource
{
    public function key(): string;

    public function tableExists(): bool;

    public function find(int $id): ?BusinessRef;

    /** The user's currently-active listing, or null. */
    public function forUser(int $userId): ?BusinessRef;
}
```

`app/Support/Availability/GenericBusinessSource.php`:

```php
<?php

namespace App\Support\Availability;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class GenericBusinessSource implements BusinessSource
{
    protected string $table = 'business_listings';

    public function key(): string
    {
        return $this->table;
    }

    public function tableExists(): bool
    {
        return Schema::hasTable($this->table);
    }

    public function find(int $id): ?BusinessRef
    {
        if (! $this->tableExists()) {
            return null;
        }

        $row = DB::table($this->table)->where('id', $id)->first();

        return $row ? $this->map($row) : null;
    }

    public function forUser(int $userId): ?BusinessRef
    {
        if (! $this->tableExists()) {
            return null;
        }

        $row = DB::table($this->table)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();

        return $row ? $this->map($row) : null;
    }

    protected function map(stdClass $row): BusinessRef
    {
        return new BusinessRef(
            id: (int) $row->id,
            name: (string) $row->business_name,
            userId: isset($row->user_id) ? (int) $row->user_id : null,
            provinceId: isset($row->province_id) ? (int) $row->province_id : null,
            districtId: isset($row->district_id) ? (int) $row->district_id : null,
            localLevelId: isset($row->local_level_id) ? (int) $row->local_level_id : null,
            gpsLat: isset($row->gps_lat) ? (float) $row->gps_lat : null,
            gpsLng: isset($row->gps_lng) ? (float) $row->gps_lng : null,
            status: (string) $row->status,
        );
    }
}
```

`app/Support/Availability/NcdaBusinessSource.php`:

```php
<?php

namespace App\Support\Availability;

/**
 * Adapter for the NCDA business-directory fork (ncda_business_listings).
 * Same column shape as business_listings, so it only overrides the table name.
 * Inherits graceful degrade (tableExists / find / forUser return null when the
 * fork is not yet merged into the tenant DB).
 */
class NcdaBusinessSource extends GenericBusinessSource
{
    protected string $table = 'ncda_business_listings';
}
```

`app/Support/Availability/BusinessSourceResolver.php`:

```php
<?php

namespace App\Support\Availability;

class BusinessSourceResolver
{
    public function for(string $key): BusinessSource
    {
        return match ($key) {
            'ncda_business_listings' => new NcdaBusinessSource,
            default => new GenericBusinessSource,
        };
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=BusinessSourceResolverTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Support/Availability/ tests/Feature/Availability/BusinessSourceResolverTest.php
git commit -m "feat(availability): business-source resolver with generic + ncda adapters"
```

---

### Task 5: Permissions seeder + install listener + deploy.sh

**Files:**
- Create: `database/seeders/AvailabilityPermissionsSeeder.php`
- Create: `app/Listeners/SeedAvailabilityPermissionsOnInstall.php`
- Modify: `deploy/deploy.sh` (add block after the PriceList block, ~line 175)
- Test: `tests/Feature/Availability/AvailabilityPermissionsTest.php`

**Interfaces:**
- Consumes: `App\Events\ModuleStateChanged` (`->tenant`, `->moduleKey`, `->isInstalled`).
- Produces: `AvailabilityPermissionsSeeder::run()` creates `availability.view/manage/moderate` and grants them to role `superadmin`; listener fires the seeder on install of `availability_networks`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\AvailabilityPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_permissions_and_grants_superadmin(): void
    {
        Role::query()->firstOrCreate(['name' => 'superadmin'], ['display_name' => 'Superadmin']);

        (new AvailabilityPermissionsSeeder)->run();

        foreach (['availability.view', 'availability.manage', 'availability.moderate'] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'availability']);
        }

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        $granted = $superadmin->permissions()->whereIn('name', [
            'availability.view', 'availability.manage', 'availability.moderate',
        ])->count();
        $this->assertSame(3, $granted);
    }

    public function test_seeder_is_idempotent(): void
    {
        Role::query()->firstOrCreate(['name' => 'superadmin'], ['display_name' => 'Superadmin']);

        (new AvailabilityPermissionsSeeder)->run();
        (new AvailabilityPermissionsSeeder)->run();

        $this->assertSame(1, Permission::query()->where('name', 'availability.view')->count());
    }
}
```

> If the `Role` factory/columns differ (e.g. no `display_name`), match `RemittancePermissionsSeeder`'s usage — but recon shows `Role::query()->where('name', 'superadmin')` is the pattern. Keep `firstOrCreate` minimal.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityPermissionsTest`
Expected: FAIL — `AvailabilityPermissionsSeeder` not found.

- [ ] **Step 3: Write the seeder + listener + deploy.sh block**

`database/seeders/AvailabilityPermissionsSeeder.php` (mirrors `RemittancePermissionsSeeder`):

```php
<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the Availability Networks module permissions for existing tenants.
 * Idempotent (updateOrCreate / syncWithoutDetaching). Mirrors RemittancePermissionsSeeder.
 */
class AvailabilityPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permDefs = [
            ['name' => 'availability.view',     'display_name' => 'View availability networks',    'group' => 'availability'],
            ['name' => 'availability.manage',   'display_name' => 'Manage availability networks',  'group' => 'availability'],
            ['name' => 'availability.moderate', 'display_name' => 'Moderate availability submissions', 'group' => 'availability'],
        ];

        foreach ($permDefs as $def) {
            Permission::query()->updateOrCreate(
                ['name' => $def['name']],
                ['display_name' => $def['display_name'], 'group' => $def['group']]
            );
        }

        $ids = Permission::query()
            ->whereIn('name', array_column($permDefs, 'name'))
            ->pluck('id');

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        if ($superadmin !== null) {
            $superadmin->permissions()->syncWithoutDetaching($ids);
        }
    }
}
```

`app/Listeners/SeedAvailabilityPermissionsOnInstall.php`:

```php
<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use Database\Seeders\AvailabilityPermissionsSeeder;

/**
 * On install of the `availability_networks` module, seed its permissions into
 * the tenant DB. Auto-discovered (no manual registration). Idempotent.
 */
class SeedAvailabilityPermissionsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'availability_networks' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(function () {
            app(AvailabilityPermissionsSeeder::class)->run();
        });
    }
}
```

In `deploy/deploy.sh`, immediately after the `PriceListPermissionsSeeder` block (~line 175), add:

```bash
# Re-seed availability_networks permissions across all tenants. Idempotent.
echo "[deploy] re-seeding availability permissions per tenant"
docker compose exec -T app php artisan tenants:run db:seed \
    --argument='class=Database\Seeders\AvailabilityPermissionsSeeder' \
    --option='force=true' || {
    echo "[deploy] WARN: AvailabilityPermissionsSeeder failed; continuing"
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityPermissionsTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add database/seeders/AvailabilityPermissionsSeeder.php app/Listeners/SeedAvailabilityPermissionsOnInstall.php deploy/deploy.sh tests/Feature/Availability/AvailabilityPermissionsTest.php
git commit -m "feat(availability): permissions seeder + install listener + deploy backfill"
```

---

### Task 6: Demo-network seeder + defaults install listener

**Files:**
- Create: `app/Services/Availability/AvailabilitySeeder.php`
- Create: `app/Listeners/SeedAvailabilityDefaultsOnInstall.php`
- Test: `tests/Feature/Availability/AvailabilityDefaultsSeederTest.php`

**Interfaces:**
- Consumes: `AvailabilityNetwork`, `AvailabilityNetworkField`, `GenericBusinessSource`/`NcdaBusinessSource` (via `Schema::hasTable`).
- Produces: `AvailabilitySeeder::seed(): void` — first-install-guarded; creates one demo network ("Rabies Vaccine Availability Network", `status=draft`) with 2 skeleton fields; picks `business_source = ncda_business_listings` if that table exists else `business_listings`. Listener fires it on install.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilitySeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityDefaultsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_one_draft_demo_network_with_fields(): void
    {
        (new AvailabilitySeeder)->seed();

        $network = AvailabilityNetwork::query()->first();
        $this->assertNotNull($network);
        $this->assertSame('draft', $network->status);
        $this->assertStringContainsStringIgnoringCase('rabies', $network->title_en);
        $this->assertGreaterThanOrEqual(1, $network->fields()->count());
    }

    public function test_seed_is_first_install_guarded(): void
    {
        (new AvailabilitySeeder)->seed();
        (new AvailabilitySeeder)->seed();

        $this->assertSame(1, AvailabilityNetwork::query()->count());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityDefaultsSeederTest`
Expected: FAIL — `AvailabilitySeeder` not found.

- [ ] **Step 3: Write the seeder + listener**

`app/Services/Availability/AvailabilitySeeder.php`:

```php
<?php

namespace App\Services\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds ONE demo network on module install (no demo submissions — those need real
 * approved businesses). First-install guarded: does nothing if any network exists,
 * so a deleted demo is never resurrected on re-toggle. Mirrors RemittanceSeeder.
 */
class AvailabilitySeeder
{
    public function seed(): void
    {
        if (AvailabilityNetwork::query()->exists()) {
            return;
        }

        $source = Schema::hasTable('ncda_business_listings')
            ? 'ncda_business_listings'
            : 'business_listings';

        $network = AvailabilityNetwork::create([
            'slug' => AvailabilityNetwork::uniqueSlug('Rabies Vaccine Availability Network'),
            'title_en' => 'Rabies Vaccine Availability Network',
            'title_ne' => 'रेबिज खोप उपलब्धता सञ्जाल',
            'description_en' => 'Find which listed providers currently stock the rabies vaccine, by district.',
            'status' => 'draft',
            'business_source' => $source,
            'settings' => ['mode' => 'counts', 'show_not_available' => true],
        ]);

        $fields = [
            ['key' => 'batch_no', 'type' => 'text', 'label_en' => 'Batch number', 'label_ne' => 'ब्याच नम्बर', 'sort_order' => 10],
            ['key' => 'stock_note', 'type' => 'textarea', 'label_en' => 'Stock note', 'label_ne' => 'स्टक टिप्पणी', 'sort_order' => 20],
        ];

        foreach ($fields as $f) {
            AvailabilityNetworkField::create([
                'network_id' => $network->id,
                'key' => $f['key'],
                'type' => $f['type'],
                'label_en' => $f['label_en'],
                'label_ne' => $f['label_ne'],
                'is_required' => false,
                'sort_order' => $f['sort_order'],
            ]);
        }
    }
}
```

`app/Listeners/SeedAvailabilityDefaultsOnInstall.php`:

```php
<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Services\Availability\AvailabilitySeeder;

/**
 * On install of `availability_networks`, seed the demo network. First-install
 * guarded inside the seeder. Auto-discovered; no manual registration.
 */
class SeedAvailabilityDefaultsOnInstall
{
    public function handle(ModuleStateChanged $event): void
    {
        if ($event->moduleKey !== 'availability_networks' || ! $event->isInstalled) {
            return;
        }

        $event->tenant->run(fn () => (new AvailabilitySeeder)->seed());
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityDefaultsSeederTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Services/Availability/AvailabilitySeeder.php app/Listeners/SeedAvailabilityDefaultsOnInstall.php tests/Feature/Availability/AvailabilityDefaultsSeederTest.php
git commit -m "feat(availability): demo-network defaults seeder + install listener"
```

---

## PHASE 1 — ADMIN

### Task 7: Networks list page + routes + nav + i18n

**Files:**
- Create: `app/Livewire/Admin/Availability/AvailabilityNetworksPage.php`
- Create: `resources/views/livewire/admin/availability/availability-networks-page.blade.php`
- Modify: `routes/tenant-web.php` (admin group)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (sidebar group)
- Create: `resources/views/components/nav-admin-availability.blade.php`
- Create: `lang/en/availability.php`, `lang/ne/availability.php`
- Test: `tests/Feature/Admin/Availability/AvailabilityNetworksPageTest.php`

**Interfaces:**
- Produces: Livewire `AvailabilityNetworksPage` with actions `createBlank()`, `togglePublish(int $id)`, `delete(int $id)`; route names `admin.availability.index`. Consumes `AvailabilityNetwork`, `PermissionHelper`, `InteractsWithToasts`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworksPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworksPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_view_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        Livewire::test(AvailabilityNetworksPage::class)->assertStatus(403);
    }

    public function test_create_blank_makes_a_draft_network(): void
    {
        $this->makeAdmin('availability.manage');

        Livewire::test(AvailabilityNetworksPage::class)->call('createBlank');

        $this->assertSame(1, AvailabilityNetwork::query()->where('status', 'draft')->count());
    }

    public function test_toggle_publish_flips_status(): void
    {
        $this->makeAdmin('availability.manage');
        $network = AvailabilityNetwork::factory()->create(['status' => 'draft']);

        Livewire::test(AvailabilityNetworksPage::class)->call('togglePublish', $network->id);

        $this->assertSame('published', $network->fresh()->status);
    }

    public function test_delete_soft_deletes_network(): void
    {
        $this->makeAdmin('availability.manage');
        $network = AvailabilityNetwork::factory()->create();

        Livewire::test(AvailabilityNetworksPage::class)->call('delete', $network->id);

        $this->assertSoftDeleted('availability_networks', ['id' => $network->id]);
    }

    private function makeAdmin(string $permission): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $perm = Permission::query()->firstOrCreate(
            ['name' => $permission],
            ['display_name' => $permission, 'group' => 'availability'],
        );
        // View is implied by manage in the UI; grant both so mount() passes.
        $view = Permission::query()->firstOrCreate(
            ['name' => 'availability.view'],
            ['display_name' => 'View', 'group' => 'availability'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id, $view->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityNetworksPageTest`
Expected: FAIL — component class not found.

- [ ] **Step 3: Write the component, view, routes, nav, icon, lang**

`app/Livewire/Admin/Availability/AvailabilityNetworksPage.php`:

```php
<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class AvailabilityNetworksPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.view')) {
            abort(403);
        }
    }

    public function createBlank(): void
    {
        $this->guardManage();

        $network = AvailabilityNetwork::create([
            'slug' => AvailabilityNetwork::uniqueSlug('Untitled Network'),
            'title_en' => 'Untitled Network',
            'status' => 'draft',
            'business_source' => 'business_listings',
            'created_by' => auth('admin')->id(),
        ]);

        $this->redirectRoute('admin.availability.networks.edit', ['network' => $network->id], navigate: true);
    }

    public function togglePublish(int $id): void
    {
        $this->guardManage();

        $network = AvailabilityNetwork::findOrFail($id);
        $network->status = $network->status === 'published' ? 'draft' : 'published';
        $network->save();

        $this->toastSuccess(__('availability.status_updated'));
    }

    public function delete(int $id): void
    {
        $this->guardManage();

        AvailabilityNetwork::findOrFail($id)->delete();

        $this->toastSuccess(__('availability.network_deleted'));
    }

    private function guardManage(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }
    }

    public function render(): View
    {
        $networks = AvailabilityNetwork::query()
            ->withCount([
                'submissions as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'submissions as approved_count' => fn ($q) => $q->where('status', 'approved'),
            ])
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.availability.availability-networks-page', [
            'networks' => $networks,
        ])->layout('layouts.dashboard');
    }
}
```

`resources/views/livewire/admin/availability/availability-networks-page.blade.php` — clone the structure of `resources/views/livewire/admin/remittance/remittance-entries-page.blade.php` (same page shell, `x-admin.*` components, pagination). Replace its body with a networks table. Minimum viable markup:

```blade
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('availability.networks_title') }}</h1>
        <button type="button" wire:click="createBlank" class="btn-primary">
            {{ __('availability.new_network') }}
        </button>
    </div>

    <div class="overflow-x-auto rounded-lg border border-border">
        <table class="min-w-full divide-y divide-border">
            <thead>
                <tr class="text-left text-sm text-text-muted">
                    <th class="px-4 py-3">{{ __('availability.col_title') }}</th>
                    <th class="px-4 py-3">{{ __('availability.col_status') }}</th>
                    <th class="px-4 py-3">{{ __('availability.col_pending') }}</th>
                    <th class="px-4 py-3">{{ __('availability.col_approved') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($networks as $network)
                    <tr class="text-sm text-text">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.availability.networks.edit', $network->id) }}"
                               class="font-medium hover:underline" wire:navigate>{{ $network->title_en }}</a>
                            <div class="text-xs text-text-muted">/availability/{{ $network->slug }}</div>
                        </td>
                        <td class="px-4 py-3">{{ __('availability.status_'.$network->status) }}</td>
                        <td class="px-4 py-3">{{ $network->pending_count }}</td>
                        <td class="px-4 py-3">{{ $network->approved_count }}</td>
                        <td class="px-4 py-3 text-right space-x-2">
                            <a href="{{ route('admin.availability.networks.fields', $network->id) }}"
                               class="text-brand-primary hover:underline" wire:navigate>{{ __('availability.fields') }}</a>
                            <button type="button" wire:click="togglePublish({{ $network->id }})"
                                    class="text-brand-primary hover:underline">
                                {{ $network->status === 'published' ? __('availability.unpublish') : __('availability.publish') }}
                            </button>
                            <button type="button"
                                    wire:click="delete({{ $network->id }})"
                                    wire:confirm="{{ __('availability.confirm_delete') }}"
                                    class="text-red-600 hover:underline">{{ __('availability.delete') }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-text-muted">{{ __('availability.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $networks->links() }}</div>
</div>
```

> Match sibling admin views for exact design tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:`) — open `resources/views/livewire/admin/remittance/remittance-entries-page.blade.php` and mirror its wrapper classes/components if the above differs from house style.

In `routes/tenant-web.php`, add near the remittance admin group (search `admin.remittance.`):

```php
Route::middleware('module:availability_networks')
    ->prefix('admin/availability')
    ->name('admin.availability.')
    ->group(function () {
        Route::get('/', \App\Livewire\Admin\Availability\AvailabilityNetworksPage::class)->name('index');
        Route::get('/networks/{network}/edit', \App\Livewire\Admin\Availability\AvailabilityNetworkForm::class)->name('networks.edit');
        Route::get('/networks/create', \App\Livewire\Admin\Availability\AvailabilityNetworkForm::class)->name('networks.create');
        Route::get('/networks/{network}/fields', \App\Livewire\Admin\Availability\AvailabilityFieldsPage::class)->name('networks.fields');
    });
```

> `AvailabilityNetworkForm` and `AvailabilityFieldsPage` are created in Tasks 8 & 10. Registering their routes now is fine — the route file references class strings; they resolve at request time. Tests for this task only hit `admin.availability.index` via `Livewire::test`, so the not-yet-existing classes don't block. If your linter/CI boot-checks route class existence, split these two route lines into their tasks instead.

In `app/Support/Navigation/AdminNavBuilder.php`, after the `remittance` block (~line 363), add:

```php
            if ($modules['availability_networks'] ?? false) {
                $rawGroups[] = [
                    'title' => __('availability.hub_title'),
                    'items' => [
                        ['label' => __('availability.hub_title'), 'route' => 'admin.availability.index', 'permission' => 'availability.view', 'icon' => 'nav-admin-availability'],
                    ],
                ];
            }
```

`resources/views/components/nav-admin-availability.blade.php` — clone an existing `resources/views/components/nav-admin-remittance.blade.php` (to inherit the exact `<svg>` wrapper attributes/classes the sidebar expects) and replace the inner `<path>` with the heroicon map-pin:

```blade
{{-- mirror the <svg ...> wrapper of nav-admin-remittance.blade.php; only the paths below change --}}
<path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
```

`lang/en/availability.php`:

```php
<?php

return [
    'hub_title' => 'Medicine Availability Locator',
    'networks_title' => 'Availability Networks',
    'new_network' => 'New network',
    'col_title' => 'Network',
    'col_status' => 'Status',
    'col_pending' => 'Pending',
    'col_approved' => 'Approved',
    'fields' => 'Fields',
    'publish' => 'Publish',
    'unpublish' => 'Unpublish',
    'delete' => 'Delete',
    'confirm_delete' => 'Delete this network and all its submissions?',
    'empty' => 'No networks yet. Create your first one.',
    'status_draft' => 'Draft',
    'status_published' => 'Published',
    'status_closed' => 'Closed',
    'status_updated' => 'Status updated.',
    'network_deleted' => 'Network deleted.',
    'network_saved' => 'Network saved.',
    'network_duplicated' => 'Network duplicated.',
    'field_saved' => 'Field saved.',
    'field_deleted' => 'Field deleted.',
];
```

`lang/ne/availability.php` — same keys with Nepali values (translate; e.g. `'hub_title' => 'औषधि उपलब्धता लोकेटर'`). Copy the en file and translate values; keep all keys.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityNetworksPageTest`
Expected: PASS (all four methods).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Livewire/Admin/Availability/AvailabilityNetworksPage.php resources/views/livewire/admin/availability/availability-networks-page.blade.php routes/tenant-web.php app/Support/Navigation/AdminNavBuilder.php resources/views/components/nav-admin-availability.blade.php lang/en/availability.php lang/ne/availability.php tests/Feature/Admin/Availability/AvailabilityNetworksPageTest.php
git commit -m "feat(availability): admin networks list + routes + sidebar + i18n"
```

---

### Task 8: Network meta form (create/edit)

**Files:**
- Create: `app/Livewire/Admin/Availability/AvailabilityNetworkForm.php`
- Create: `resources/views/livewire/admin/availability/availability-network-form.blade.php`
- Test: `tests/Feature/Admin/Availability/AvailabilityNetworkFormTest.php`

**Interfaces:**
- Consumes: `AvailabilityNetwork::uniqueSlug`.
- Produces: Livewire `AvailabilityNetworkForm` with public props (`title_en`, `title_ne`, `description_en`, `description_ne`, `status`, `business_source`), `mount(?AvailabilityNetwork $network = null)`, `save()`. On create it mints a unique slug from `title_en`; on edit the slug is stable.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworkForm;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworkFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_saves_network_with_unique_slug(): void
    {
        $this->makeAdmin();

        Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', 'Rabies Vaccine')
            ->set('status', 'draft')
            ->set('business_source', 'business_listings')
            ->call('save')
            ->assertHasNoErrors();

        $network = AvailabilityNetwork::firstWhere('title_en', 'Rabies Vaccine');
        $this->assertNotNull($network);
        $this->assertSame('rabies-vaccine', $network->slug);
    }

    public function test_edit_keeps_slug_stable(): void
    {
        $this->makeAdmin();
        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine', 'title_en' => 'Rabies Vaccine']);

        Livewire::test(AvailabilityNetworkForm::class, ['network' => $network])
            ->set('title_en', 'Rabies Vaccine (2026)')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('rabies-vaccine', $network->fresh()->slug);
        $this->assertSame('Rabies Vaccine (2026)', $network->fresh()->title_en);
    }

    public function test_title_en_is_required(): void
    {
        $this->makeAdmin();

        Livewire::test(AvailabilityNetworkForm::class)
            ->set('title_en', '')
            ->call('save')
            ->assertHasErrors(['title_en']);
    }

    private function makeAdmin(): void
    {
        $admin = AdminUser::factory()->create();
        foreach (['availability.view', 'availability.manage'] as $name) {
            $p = Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name, 'group' => 'availability']);
            $admin->permissions()->syncWithoutDetaching([$p->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityNetworkFormTest`
Expected: FAIL — component not found.

- [ ] **Step 3: Write the component + view**

`app/Livewire/Admin/Availability/AvailabilityNetworkForm.php`:

```php
<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AvailabilityNetworkForm extends Component
{
    use InteractsWithToasts;

    public ?int $networkId = null;

    public string $title_en = '';
    public ?string $title_ne = null;
    public ?string $description_en = null;
    public ?string $description_ne = null;
    public string $status = 'draft';
    public string $business_source = 'business_listings';

    public function mount(?AvailabilityNetwork $network = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        if ($network && $network->exists) {
            $this->networkId = $network->id;
            $this->title_en = $network->title_en;
            $this->title_ne = $network->title_ne;
            $this->description_en = $network->description_en;
            $this->description_ne = $network->description_ne;
            $this->status = $network->status;
            $this->business_source = $network->business_source;
        }
    }

    protected function rules(): array
    {
        return [
            'title_en' => ['required', 'string', 'max:160'],
            'title_ne' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published,closed'],
            'business_source' => ['required', 'string', 'max:64'],
        ];
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $data = $this->validate();

        if ($this->networkId === null) {
            $network = new AvailabilityNetwork;
            $network->slug = AvailabilityNetwork::uniqueSlug($this->title_en);
            $network->created_by = auth('admin')->id();
        } else {
            $network = AvailabilityNetwork::findOrFail($this->networkId);
        }

        $network->fill($data);
        $network->save();
        $this->networkId = $network->id;

        $this->toastSuccess(__('availability.network_saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.availability.availability-network-form')
            ->layout('layouts.dashboard');
    }
}
```

`resources/views/livewire/admin/availability/availability-network-form.blade.php` — a standard admin form. Minimum viable:

```blade
<div class="max-w-2xl space-y-6">
    <h1 class="text-xl font-semibold text-text">{{ __('availability.network_saved') ? __('availability.networks_title') : '' }}</h1>

    <form wire:submit="save" class="space-y-4">
        <div>
            <label class="block text-sm text-text-muted">{{ __('availability.col_title') }} (EN)</label>
            <input type="text" wire:model="title_en" class="mt-1 w-full rounded border border-border px-3 py-2" />
            @error('title_en') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-sm text-text-muted">{{ __('availability.col_title') }} (NE)</label>
            <input type="text" wire:model="title_ne" class="mt-1 w-full rounded border border-border px-3 py-2" />
        </div>
        <div>
            <label class="block text-sm text-text-muted">Description (EN)</label>
            <textarea wire:model="description_en" rows="3" class="mt-1 w-full rounded border border-border px-3 py-2"></textarea>
        </div>
        <div>
            <label class="block text-sm text-text-muted">{{ __('availability.col_status') }}</label>
            <select wire:model="status" class="mt-1 w-full rounded border border-border px-3 py-2">
                <option value="draft">{{ __('availability.status_draft') }}</option>
                <option value="published">{{ __('availability.status_published') }}</option>
                <option value="closed">{{ __('availability.status_closed') }}</option>
            </select>
        </div>
        <div>
            <label class="block text-sm text-text-muted">Business source</label>
            <select wire:model="business_source" class="mt-1 w-full rounded border border-border px-3 py-2">
                <option value="business_listings">business_listings</option>
                <option value="ncda_business_listings">ncda_business_listings</option>
            </select>
        </div>
        <button type="submit" class="btn-primary">{{ __('availability.network_saved') }}</button>
    </form>
</div>
```

> Replace the stray `__('availability.network_saved')` used as a button label with a dedicated `save` key if you prefer — add `'save' => 'Save'` to both lang files and use `__('availability.save')`. Mirror a sibling admin form (e.g. `remittance-entry-form.blade.php`) for house-style inputs/buttons.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityNetworkFormTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Livewire/Admin/Availability/AvailabilityNetworkForm.php resources/views/livewire/admin/availability/availability-network-form.blade.php lang/en/availability.php lang/ne/availability.php tests/Feature/Admin/Availability/AvailabilityNetworkFormTest.php
git commit -m "feat(availability): network meta create/edit form with stable slug"
```

---

### Task 9: Duplicate a network (deep copy)

**Files:**
- Modify: `app/Livewire/Admin/Availability/AvailabilityNetworksPage.php` (add `duplicate(int $id)`)
- Modify: `resources/views/livewire/admin/availability/availability-networks-page.blade.php` (add a Duplicate button)
- Test: `tests/Feature/Admin/Availability/AvailabilityNetworkDuplicateTest.php`

**Interfaces:**
- Consumes: `AvailabilityNetwork::uniqueSlug`, `AvailabilityNetworkField`.
- Produces: `AvailabilityNetworksPage::duplicate(int $id)` — clones the network (fresh unique slug, `status=draft`, title suffixed " (copy)") and deep-copies its fields; does NOT copy submissions.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityNetworksPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNetworkDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_duplicate_clones_network_and_fields_but_not_submissions(): void
    {
        $admin = AdminUser::factory()->create();
        foreach (['availability.view', 'availability.manage'] as $name) {
            $p = Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name, 'group' => 'availability']);
            $admin->permissions()->syncWithoutDetaching([$p->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine', 'title_en' => 'Rabies Vaccine', 'status' => 'published']);
        AvailabilityNetworkField::factory()->count(3)->create(['network_id' => $network->id]);
        AvailabilitySubmission::factory()->create(['network_id' => $network->id]);

        Livewire::test(AvailabilityNetworksPage::class)->call('duplicate', $network->id);

        $copy = AvailabilityNetwork::query()->where('id', '!=', $network->id)->latest('id')->first();
        $this->assertNotNull($copy);
        $this->assertNotSame($network->slug, $copy->slug);
        $this->assertSame('draft', $copy->status);
        $this->assertSame(3, $copy->fields()->count());
        $this->assertSame(0, $copy->submissions()->count());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityNetworkDuplicateTest`
Expected: FAIL — `Method duplicate does not exist`.

- [ ] **Step 3: Add the `duplicate` action**

In `app/Livewire/Admin/Availability/AvailabilityNetworksPage.php`, add:

```php
    public function duplicate(int $id): void
    {
        $this->guardManage();

        $source = \App\Models\AvailabilityNetwork::with('fields')->findOrFail($id);

        $copy = $source->replicate(['created_at', 'updated_at', 'deleted_at']);
        $copy->slug = \App\Models\AvailabilityNetwork::uniqueSlug($source->title_en.' copy');
        $copy->title_en = $source->title_en.' (copy)';
        $copy->status = 'draft';
        $copy->created_by = auth('admin')->id();
        $copy->save();

        foreach ($source->fields as $field) {
            $newField = $field->replicate(['created_at', 'updated_at']);
            $newField->network_id = $copy->id;
            $newField->save();
        }

        $this->toastSuccess(__('availability.network_duplicated'));
    }
```

In the list view, add a Duplicate button next to the others:

```blade
                            <button type="button" wire:click="duplicate({{ $network->id }})"
                                    class="text-brand-primary hover:underline">{{ __('availability.duplicate') }}</button>
```

Add `'duplicate' => 'Duplicate',` to both lang files.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityNetworkDuplicateTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Livewire/Admin/Availability/AvailabilityNetworksPage.php resources/views/livewire/admin/availability/availability-networks-page.blade.php lang/en/availability.php lang/ne/availability.php tests/Feature/Admin/Availability/AvailabilityNetworkDuplicateTest.php
git commit -m "feat(availability): duplicate a network with its fields (not submissions)"
```

---

### Task 10: Field builder (network fields CRUD)

**Files:**
- Create: `app/Livewire/Admin/Availability/AvailabilityFieldsPage.php`
- Create: `resources/views/livewire/admin/availability/availability-fields-page.blade.php`
- Test: `tests/Feature/Admin/Availability/AvailabilityFieldsPageTest.php`

**Interfaces:**
- Consumes: `AvailabilityNetwork`, `AvailabilityNetworkField`, `FieldType::ALL`.
- Produces: Livewire `AvailabilityFieldsPage` scoped to one network via `mount(AvailabilityNetwork $network)`; actions `save()` (auto snake_case `key` from `label_en`, unique per network, immutable on edit), `edit(int $id)`, `delete(int $id)`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityFieldsPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityFieldsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_field_generates_snake_case_key_scoped_to_network(): void
    {
        $network = $this->networkAsManager();

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasNoErrors();

        $field = AvailabilityNetworkField::firstWhere('label_en', 'Batch Number');
        $this->assertNotNull($field);
        $this->assertSame('batch_number', $field->key);
        $this->assertSame($network->id, $field->network_id);
    }

    public function test_same_key_allowed_in_different_networks(): void
    {
        $network = $this->networkAsManager();
        $other = AvailabilityNetwork::factory()->create();
        AvailabilityNetworkField::factory()->create(['network_id' => $other->id, 'key' => 'batch_number', 'label_en' => 'Batch Number']);

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, AvailabilityNetworkField::where('network_id', $network->id)->where('key', 'batch_number')->count());
    }

    public function test_duplicate_key_within_same_network_is_rejected(): void
    {
        $network = $this->networkAsManager();
        AvailabilityNetworkField::factory()->create(['network_id' => $network->id, 'key' => 'batch_number', 'label_en' => 'Batch Number']);

        Livewire::test(AvailabilityFieldsPage::class, ['network' => $network])
            ->set('form.label_en', 'Batch Number')
            ->set('form.type', 'text')
            ->call('save')
            ->assertHasErrors('form.label_en');
    }

    private function networkAsManager(): AvailabilityNetwork
    {
        $admin = AdminUser::factory()->create();
        $p = Permission::query()->firstOrCreate(['name' => 'availability.manage'], ['display_name' => 'Manage', 'group' => 'availability']);
        $admin->permissions()->syncWithoutDetaching([$p->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return AvailabilityNetwork::factory()->create();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AvailabilityFieldsPageTest`
Expected: FAIL — component not found.

- [ ] **Step 3: Write the component + view**

`app/Livewire/Admin/Availability/AvailabilityFieldsPage.php`:

```php
<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Support\Forms\FieldType;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class AvailabilityFieldsPage extends Component
{
    use InteractsWithToasts;

    public int $networkId;

    /** @var array{id: int|null, label_en: string, label_ne: ?string, type: string, is_required: bool} */
    public array $form = [
        'id' => null,
        'label_en' => '',
        'label_ne' => null,
        'type' => 'text',
        'is_required' => false,
    ];

    public function mount(AvailabilityNetwork $network): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $this->networkId = $network->id;
    }

    protected function rules(): array
    {
        return [
            'form.label_en' => ['required', 'string', 'max:160'],
            'form.label_ne' => ['nullable', 'string', 'max:160'],
            'form.type' => ['required', Rule::in(FieldType::ALL)],
            'form.is_required' => ['boolean'],
        ];
    }

    public function edit(int $id): void
    {
        $field = AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($id);
        $this->form = [
            'id' => $field->id,
            'label_en' => $field->label_en,
            'label_ne' => $field->label_ne,
            'type' => $field->type,
            'is_required' => (bool) $field->is_required,
        ];
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $this->validate();

        if ($this->form['id'] === null) {
            $key = $this->uniqueKey($this->form['label_en']);
            if ($key === null) {
                $this->addError('form.label_en', __('availability.duplicate_key'));

                return;
            }

            AvailabilityNetworkField::create([
                'network_id' => $this->networkId,
                'key' => $key,
                'type' => $this->form['type'],
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'],
                'is_required' => $this->form['is_required'],
                'sort_order' => (int) (AvailabilityNetworkField::where('network_id', $this->networkId)->max('sort_order') ?? 0) + 10,
            ]);
        } else {
            $field = AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($this->form['id']);
            // key is immutable on edit
            $field->update([
                'type' => $this->form['type'],
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'],
                'is_required' => $this->form['is_required'],
            ]);
        }

        $this->resetForm();
        $this->toastSuccess(__('availability.field_saved'));
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($id)->delete();
        $this->toastSuccess(__('availability.field_deleted'));
    }

    /** snake_case key from label, unique within this network; null if it collides. */
    private function uniqueKey(string $label): ?string
    {
        $key = Str::slug($label, '_') ?: 'field';

        $exists = AvailabilityNetworkField::where('network_id', $this->networkId)
            ->where('key', $key)
            ->exists();

        return $exists ? null : $key;
    }

    private function resetForm(): void
    {
        $this->form = ['id' => null, 'label_en' => '', 'label_ne' => null, 'type' => 'text', 'is_required' => false];
    }

    public function render(): View
    {
        $network = AvailabilityNetwork::findOrFail($this->networkId);
        $fields = AvailabilityNetworkField::where('network_id', $this->networkId)
            ->orderBy('sort_order')
            ->get();

        return view('livewire.admin.availability.availability-fields-page', [
            'network' => $network,
            'fields' => $fields,
            'types' => FieldType::ALL,
        ])->layout('layouts.dashboard');
    }
}
```

`resources/views/livewire/admin/availability/availability-fields-page.blade.php` — clone `resources/views/livewire/admin/remittance/remittance-fields-page.blade.php` structure (a list of fields + an add/edit form). Minimum viable:

```blade
<div class="max-w-3xl space-y-6">
    <h1 class="text-xl font-semibold text-text">{{ $network->title_en }} — {{ __('availability.fields') }}</h1>

    <form wire:submit="save" class="space-y-3 rounded-lg border border-border p-4">
        <div>
            <label class="block text-sm text-text-muted">{{ __('availability.col_title') }} (EN)</label>
            <input type="text" wire:model="form.label_en" class="mt-1 w-full rounded border border-border px-3 py-2" />
            @error('form.label_en') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-sm text-text-muted">Type</label>
            <select wire:model="form.type" class="mt-1 w-full rounded border border-border px-3 py-2">
                @foreach ($types as $t)
                    <option value="{{ $t }}">{{ $t }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm text-text">
            <input type="checkbox" wire:model="form.is_required" /> {{ __('availability.required') ?? 'Required' }}
        </label>
        <button type="submit" class="btn-primary">{{ __('availability.field_saved') }}</button>
    </form>

    <ul class="divide-y divide-border rounded-lg border border-border">
        @forelse ($fields as $field)
            <li class="flex items-center justify-between px-4 py-3 text-sm text-text">
                <span>{{ $field->label_en }} <span class="text-text-muted">({{ $field->type }} · {{ $field->key }})</span></span>
                <span class="space-x-2">
                    <button type="button" wire:click="edit({{ $field->id }})" class="text-brand-primary hover:underline">{{ __('availability.edit') ?? 'Edit' }}</button>
                    <button type="button" wire:click="delete({{ $field->id }})" wire:confirm="Delete field?" class="text-red-600 hover:underline">{{ __('availability.delete') }}</button>
                </span>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-text-muted">{{ __('availability.no_fields') ?? 'No fields yet.' }}</li>
        @endforelse
    </ul>
</div>
```

Add lang keys used above (`edit`, `required`, `no_fields`, `duplicate_key`) to both `lang/en/availability.php` and `lang/ne/availability.php`:

```php
    'edit' => 'Edit',
    'required' => 'Required',
    'no_fields' => 'No fields yet.',
    'duplicate_key' => 'A field with this name already exists in this network.',
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AvailabilityFieldsPageTest`
Expected: PASS (all three methods).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/availability-networks" ] || { echo "ABORT wrong branch"; exit 1; }
git add app/Livewire/Admin/Availability/AvailabilityFieldsPage.php resources/views/livewire/admin/availability/availability-fields-page.blade.php lang/en/availability.php lang/ne/availability.php tests/Feature/Admin/Availability/AvailabilityFieldsPageTest.php
git commit -m "feat(availability): per-network field builder (CRUD, unique key per network)"
```

---

## Final verification

- [ ] **Run the whole module test group**

Run: `php artisan test --filter=Availability`
Expected: all Phase 0 + Phase 1 tests PASS.

- [ ] **Manual smoke (optional, needs a local tenant)** — enable the module via the App Store toggle for a local tenant, confirm the demo "Rabies Vaccine Availability Network" appears in `admin/availability`, create/duplicate/publish a network, and add a field. (Follow the memory note for running a tenant site locally.)

- [ ] **Adversarial review gate** — before opening a PR, run the review specialist over the full diff (`git diff main...feature/availability-networks`). Green tests alone are not the gate.

---

## Self-Review (author's check against the spec)

**Spec coverage (Phase 0 + Phase 1 scope only):**
- §4.1–4.4 data model → Task 2 (tables), Task 3 (models/casts). ✓ (submissions/audit tables created now; their *workflow* is Phase 2, out of scope here.)
- §5 resolver → Task 4. ✓ (`tableExists()` degrade tested.)
- §6 wiring: manifest → Task 1; permissions seeder + listener + deploy.sh → Task 5; demo network → Task 6; nav/menu + routes → Task 7. ✓ (Public `MenuTree` node is deferred to the public-page phase — no public route exists yet, so adding the node now would point at a missing route. Noted, not a gap.)
- §7 admin: networks list/create/duplicate/publish → Tasks 7–9; field builder → Task 10. ✓ Moderation queue = Phase 2 (out of scope).

**Deferred to later phases (explicitly not in this plan):** submission modal + `/me/availability` API + moderation (Phase 2); public map/list + public API (Phase 3); mobile (Phase 4); reports/export (Phase 5); NCDA cutover (Phase 6). Each gets its own plan.

**Placeholder scan:** no TBD/TODO; every code step shows full code; Blade views give complete minimum-viable markup plus an explicit "mirror sibling view for house style" instruction (not a placeholder — the tests assert behavior, not markup).

**Type consistency:** `AvailabilityNetwork::uniqueSlug` (Task 3) used in Tasks 6/8/9. `BusinessSource`/`BusinessRef` signatures (Task 4) stable. `FieldType::ALL` referenced in Tasks 3 & 10 (verify the constant name against `app/Support/Forms/FieldType.php` at Task 3, as instructed). Permission strings `availability.view/manage/moderate` consistent across Tasks 1/5/7/8/10. Component/route names (`admin.availability.index`, `.networks.edit`, `.networks.fields`) consistent between Task 7 routes and Tasks 8/10 components.
