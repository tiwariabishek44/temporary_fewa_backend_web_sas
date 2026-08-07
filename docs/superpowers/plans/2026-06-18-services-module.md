# Services Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a per-tenant **Services** module — superadmin-toggleable, with three tenant-admin pages (Add Service, Service Categories, Custom Fields), a tenant-defined typed custom-field engine, server-side definition-driven validation, tenant-isolated data, and enabled-tenant-only seeding of sensible defaults + example data.

**Architecture:** Mirror the in-house **Professionals JSON custom-field engine** (`app/Services/Professionals/ProfessionalFieldValidator.php`, `app/Models/ProfessionalFieldDefinition.php`), *not* the Business Directory EAV engine — because we need native multi-select + yes/no and a centralized server-side validator. Three tenant-DB tables: `service_categories`, `service_field_definitions` (flat, tenant-wide — NO category FK), `services` (holds a nullable `service_category_id` FK + a `custom_fields` JSON blob keyed by definition `key`). Every field except Category is a deletable field-definition; **Category** is a structural FK populated from the categories table. A `ServiceFieldValidator` builds Laravel rules from the definitions so validation is server-side and definition-driven. Tenant isolation is automatic (DB-per-tenant — models need no `tenant_id` and no global scope). Module gating reuses the existing `config/modules.php` manifest + `module:services` middleware + `AdminNavBuilder` `if ($modules['services'])` pattern. Seeding hangs off the `ModuleStateChanged` event via a `SeedServicesDefaultsOnInstall` listener (mirror `app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php`).

**Tech Stack:** Laravel 12, Livewire 3, MySQL (DB-per-tenant via stancl/tenancy), Tailwind 4, PHPUnit with the `RefreshTwoDatabases` trait.

## Global Constraints

- **Scope this round: ADMIN ONLY.** No public website pages, no `/api/v1/*` endpoints, no mobile. (So no `ApiEndpointDescriptionsSeeder` change is needed this round.)
- **No Branch entity.** "Branch(es) that provide the service" is a plain optional short-text *default field definition* (`type=text`). Do NOT create any Branch model/table/relationship.
- **Tenant isolation is structural** (DB-per-tenant). Models use the default connection (tenant-switched per request). Do NOT add `tenant_id` columns or global scopes.
- **Bilingual fields** use `_en` / `_ne` suffixes; `_ne` is nullable. Field-definition labels are `label_en` (required) + `label_ne` (nullable).
- **Field types (canonical 7):** `text`, `textarea`, `number`, `date`, `select`, `multiselect`, `boolean`. Map from the spec: short text→`text`, long text→`textarea`, dropdown→`select`, multi-select→`multiselect`, yes/no→`boolean`.
- **Stable internal key:** every field definition has an immutable `key` (regex `^[a-z][a-z0-9_]*$`, max 64). The key NEVER changes when the label is renamed.
- **Tenant admin design tokens only:** `text-text`, `text-text-muted`, `border-border`, `bg-surface`, `bg-brand-primary`, `text-status-danger`; sharp edges; **no `dark:` variants**. Match `resources/views/components/business-directory/listing-form-fields.blade.php` and existing admin Livewire views.
- **Permissions-first RBAC:** gate routes/components with `admin.permission:services.*`. Seed `services.view`, `services.manage`, `services.categories.manage`, `services.fields.manage` and attach to the tenant admin role exactly the way an existing module (e.g. `voting.*` / `legal_documents.*`) does.
- **Tenant schema dump:** after adding tenant migrations, regenerate `database/schema/tenant-schema.sql` with `php artisan tenants:dump-schema` — NEVER hand-edit it. Commit the regenerated dump.
- **Commit hygiene:** every commit chains a branch guard and stages explicit paths only:
  ```bash
  [ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT wrong branch"; exit 1; }
  git add <explicit paths>   # NEVER git add -A / git add .
  git commit -m "..."
  ```
  Do NOT stage `phpunit.xml`, `.env`, or `vendor` (the worktree's `phpunit.xml` is locally edited to point at the `lak_services_*` test DB pair and must stay local).
- **Run tests from the worktree:** `php artisan test <path>` (the worktree's `phpunit.xml` already targets `lak_services_central` / `lak_services_tenant`).

---

## File Structure

**Create (tenant migrations — `database/migrations/tenant/`):**
- `2026_06_18_100100_create_service_categories_table.php`
- `2026_06_18_100200_create_service_field_definitions_table.php`
- `2026_06_18_100300_create_services_table.php`

**Create (models — `app/Models/`):**
- `ServiceCategory.php`, `ServiceFieldDefinition.php`, `Service.php`

**Create (factories — `database/factories/`):**
- `ServiceCategoryFactory.php`, `ServiceFieldDefinitionFactory.php`, `ServiceFactory.php`

**Create (services — `app/Services/Services/`):**
- `ServiceFieldValidator.php` — definition→rules
- `ServiceService.php` — persistence (sanitize keys, coerce types, save)
- `ServiceSeeder.php` — pure seeding logic (default fields + sample categories + example services), called by the listener

**Create (listener — `app/Listeners/`):**
- `SeedServicesDefaultsOnInstall.php` (mirror `SeedBusinessDirectoryDefaultsOnInstall.php`)

**Create (Livewire — `app/Livewire/Admin/Services/`):**
- `CustomFieldsPage.php`, `CategoriesPage.php`, `ServicesPage.php` (list), `ServiceForm.php` (add/edit)

**Create (views — `resources/views/livewire/admin/services/`):**
- `custom-fields-page.blade.php`, `categories-page.blade.php`, `services-page.blade.php`, `service-form.blade.php`

**Modify:**
- `config/modules.php` — add the `services` manifest entry
- `database/seeders/ModuleSectorSeeder.php` data path — (auto from manifest `default_sectors`; just run the seeder) 
- the module-permissions seeder (find the one seeding `voting.*` / `legal_documents.*`) — add `services.*`
- `routes/tenant-web.php` — add the `module:services` admin route group (verify this is the file holding the `module:loans`/`module:voting` groups)
- `app/Support/Navigation/AdminNavBuilder.php` — add the `if ($modules['services'] ?? false)` nav block
- `database/schema/tenant-schema.sql` — regenerate via artisan

**Test (create):**
- `tests/Unit/Modules/Services/ServiceFieldValidatorTest.php`
- `tests/Feature/Services/ServiceServiceTest.php`
- `tests/Feature/Services/ServiceSeederTest.php`
- `tests/Feature/Admin/Services/CustomFieldsPageTest.php`
- `tests/Feature/Admin/Services/ServiceFormTest.php`

---

## Task 1: Data model — migrations, models, factories

**Files:**
- Create: `database/migrations/tenant/2026_06_18_100100_create_service_categories_table.php`
- Create: `database/migrations/tenant/2026_06_18_100200_create_service_field_definitions_table.php`
- Create: `database/migrations/tenant/2026_06_18_100300_create_services_table.php`
- Create: `app/Models/ServiceCategory.php`, `app/Models/ServiceFieldDefinition.php`, `app/Models/Service.php`
- Create: `database/factories/ServiceCategoryFactory.php`, `database/factories/ServiceFieldDefinitionFactory.php`, `database/factories/ServiceFactory.php`
- Test: `tests/Feature/Services/ServiceModelTest.php`

**Interfaces:**
- Produces: `ServiceCategory` (`name_en`, `name_ne`, `sort_order`, `is_active`; `services()` hasMany). `ServiceFieldDefinition` (`key`, `label_en`, `label_ne`, `type`, `options[]`, `required`, `is_default`, `sort_order`; const `TYPES`). `Service` (`service_category_id`, `custom_fields[]`, `is_example`, `is_active`, `sort_order`; `category()` belongsTo; `displayTitle(): string`).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/Services/ServiceModelTest.php
namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases; // confirm exact trait namespace from an existing tenant test

class ServiceModelTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_service_belongs_to_category_and_casts_custom_fields(): void
    {
        $cat = ServiceCategory::create(['name_en' => 'General', 'sort_order' => 10, 'is_active' => true]);
        $svc = Service::create([
            'service_category_id' => $cat->id,
            'custom_fields' => ['title_en' => 'Passport Help', 'fees' => 500],
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->assertSame($cat->id, $svc->category->id);
        $this->assertIsArray($svc->fresh()->custom_fields);
        $this->assertSame('Passport Help', $svc->fresh()->custom_fields['title_en']);
        $this->assertSame('Passport Help', $svc->displayTitle());
    }

    public function test_field_definition_casts_options_and_flags(): void
    {
        $def = ServiceFieldDefinition::create([
            'key' => 'priority', 'label_en' => 'Priority', 'type' => 'select',
            'options' => [['value' => 'high', 'label_en' => 'High'], ['value' => 'low', 'label_en' => 'Low']],
            'required' => true, 'is_default' => false, 'sort_order' => 100,
        ]);
        $this->assertIsArray($def->fresh()->options);
        $this->assertTrue($def->fresh()->required);
        $this->assertContains('select', ServiceFieldDefinition::TYPES);
    }
}
```

- [ ] **Step 2: Run it — expect failure** (`Class "App\Models\Service" not found`)

```bash
php artisan test tests/Feature/Services/ServiceModelTest.php
```

- [ ] **Step 3: Write the migrations**

`2026_06_18_100100_create_service_categories_table.php`:
```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 160);
            $table->string('name_ne', 160)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('service_categories'); }
};
```

`2026_06_18_100200_create_service_field_definitions_table.php`:
```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('service_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('label_en', 160);
            $table->string('label_ne', 160)->nullable();
            // types: text, textarea, number, date, select, multiselect, boolean
            $table->enum('type', ['text', 'textarea', 'number', 'date', 'select', 'multiselect', 'boolean']);
            $table->json('options')->nullable(); // [{value,label_en,label_ne}] for select/multiselect
            $table->boolean('required')->default(false);
            $table->boolean('is_default')->default(false); // seeded default field (still deletable)
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamps();
            $table->unique('key', 'service_field_defs_key_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('service_field_definitions'); }
};
```

`2026_06_18_100300_create_services_table.php`:
```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->nullable()
                ->constrained('service_categories')->nullOnDelete();
            $table->json('custom_fields')->nullable(); // {key: value} keyed by field definition key
            $table->boolean('is_example')->default(false)->index(); // seeded demo rows, easy to find/delete
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('services'); }
};
```

- [ ] **Step 4: Write the models**

`app/Models/ServiceCategory.php`:
```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCategory extends Model
{
    use HasFactory;

    protected $fillable = ['name_en', 'name_ne', 'sort_order', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
```

`app/Models/ServiceFieldDefinition.php`:
```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceFieldDefinition extends Model
{
    use HasFactory;

    public const TYPES = ['text', 'textarea', 'number', 'date', 'select', 'multiselect', 'boolean'];

    protected $fillable = ['key', 'label_en', 'label_ne', 'type', 'options', 'required', 'is_default', 'sort_order'];
    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];
}
```

`app/Models/Service.php`:
```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    use HasFactory;

    protected $fillable = ['service_category_id', 'custom_fields', 'is_example', 'is_active', 'sort_order'];
    protected $casts = [
        'custom_fields' => 'array',
        'is_example' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** Best-effort display label even if the tenant deleted the Title field. */
    public function displayTitle(): string
    {
        $cf = $this->custom_fields ?? [];
        return $cf['title_en'] ?? $cf['title_ne'] ?? ('Service #' . $this->id);
    }
}
```

- [ ] **Step 5: Write the three factories** (minimal). Example `ServiceFieldDefinitionFactory.php`:
```php
<?php
namespace Database\Factories;

use App\Models\ServiceFieldDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceFieldDefinitionFactory extends Factory
{
    protected $model = ServiceFieldDefinition::class;

    public function definition(): array
    {
        return [
            'key' => 'field_' . $this->faker->unique()->numberBetween(1, 99999),
            'label_en' => $this->faker->words(2, true),
            'label_ne' => null,
            'type' => 'text',
            'options' => null,
            'required' => false,
            'is_default' => false,
            'sort_order' => 0,
        ];
    }
}
```
(Write `ServiceCategoryFactory` with `name_en`/`sort_order`/`is_active`, and `ServiceFactory` with `custom_fields`/`is_example=false`/`is_active=true` analogously.)

- [ ] **Step 6: Run the test — expect PASS**
```bash
php artisan test tests/Feature/Services/ServiceModelTest.php
```

- [ ] **Step 7: Regenerate tenant schema dump & commit**
```bash
php artisan tenants:dump-schema   # regenerates database/schema/tenant-schema.sql
[ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT"; exit 1; }
git add database/migrations/tenant/2026_06_18_10*_*.php app/Models/Service*.php database/factories/Service*Factory.php tests/Feature/Services/ServiceModelTest.php database/schema/tenant-schema.sql
git commit -m "feat(services): tenant tables, models, factories for Services module"
```
> If `tenants:dump-schema` cannot run in the worktree (needs a fully-migrated tenant DB), note it and commit migrations without the dump; the orchestrator will regenerate the dump on main before deploy. Migrations still apply to existing tenants via `tenants:migrate`.

---

## Task 2: Module registration + permissions + sector availability

**Files:**
- Modify: `config/modules.php` (add `services` entry — mirror the `professionals` entry's key set exactly)
- Modify: the module-permissions seeder that defines `voting.*` / `legal_documents.*` (find via `grep -rn "voting.manage\|legal_documents" database/seeders app/`) — add the four `services.*` permissions and attach to the tenant admin role
- Test: `tests/Feature/Services/ServicesModuleRegistrationTest.php`

**Interfaces:**
- Produces: module key `services` registered; `ModuleRegistry::exists('services') === true`; permissions `services.view|manage|categories.manage|fields.manage` seeded.

- [ ] **Step 1: Write the failing test**
```php
<?php
// tests/Feature/Services/ServicesModuleRegistrationTest.php
namespace Tests\Feature\Services;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ServicesModuleRegistrationTest extends TestCase
{
    public function test_services_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('services'));
        $mod = ModuleRegistry::get('services');
        $this->assertSame('Services', $mod->name);
    }

    public function test_services_module_config_has_permissions(): void
    {
        $perms = config('modules.services.permissions');
        $this->assertContains('services.view', $perms);
        $this->assertContains('services.manage', $perms);
        $this->assertContains('services.categories.manage', $perms);
        $this->assertContains('services.fields.manage', $perms);
    }
}
```

- [ ] **Step 2: Run — expect failure**
```bash
php artisan test tests/Feature/Services/ServicesModuleRegistrationTest.php
```

- [ ] **Step 3: Add the manifest entry** to `config/modules.php` (place near other Content modules; copy the exact key set used by `professionals`/`voting`, adjusting values):
```php
'services' => [
    'name' => 'Services',
    'description' => 'Tenant-defined service catalogue with custom typed fields and categories.',
    'icon' => 'briefcase',
    'color' => 'indigo',
    'category' => 'Content',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null, // match the key name used by sibling entries; null = not plan-gated
    'requires' => [],
    'permissions' => ['services.view', 'services.manage', 'services.categories.manage', 'services.fields.manage'],
],
```
> Read the `professionals` entry in full first and match its exact keys (names may differ slightly, e.g. `plan_capability`). Do not invent keys the loader doesn't read.

- [ ] **Step 4: Seed the permissions** — mirror exactly how an existing module seeds its perms. Find it:
```bash
grep -rn "voting.manage\|legal_documents.manage\|'voting\\.'" database/seeders app/Services/Modules app/Listeners
```
Add the four `services.*` permissions in the same place/way (same `Permission::firstOrCreate` + role attach pattern) so they survive `php artisan db:seed` and the deploy permissions step. Run it locally to confirm idempotency.

- [ ] **Step 5: Run the test — expect PASS**, then run the ModuleSectorSeeder so `services` becomes available to sectors:
```bash
php artisan test tests/Feature/Services/ServicesModuleRegistrationTest.php
# availability seed reads default_sectors=['*'] from the manifest:
php artisan db:seed --class=ModuleSectorSeeder
```

- [ ] **Step 6: Commit**
```bash
[ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT"; exit 1; }
git add config/modules.php database/seeders/<the-permissions-seeder>.php tests/Feature/Services/ServicesModuleRegistrationTest.php
git commit -m "feat(services): register module manifest entry + services.* permissions"
```

---

## Task 3: ServiceFieldValidator (definition-driven server-side rules)

**Files:**
- Create: `app/Services/Services/ServiceFieldValidator.php`
- Test: `tests/Unit/Modules/Services/ServiceFieldValidatorTest.php`

**Interfaces:**
- Consumes: `ServiceFieldDefinition` (Task 1).
- Produces: `ServiceFieldValidator::rulesFor(): array<string, array<int,string>>` — keys prefixed `custom_fields.{key}` (plus `custom_fields.{key}.*` for multiselect). Reads ALL definitions (tenant-wide; no category arg).

- [ ] **Step 1: Write the failing test**
```php
<?php
// tests/Unit/Modules/Services/ServiceFieldValidatorTest.php
namespace Tests\Unit\Modules\Services;

use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceFieldValidator;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases;

class ServiceFieldValidatorTest extends TestCase
{
    use RefreshTwoDatabases;

    private function def(array $o): ServiceFieldDefinition
    {
        return ServiceFieldDefinition::create(array_merge([
            'key' => 'k', 'label_en' => 'L', 'type' => 'text',
            'required' => false, 'is_default' => false, 'sort_order' => 0,
        ], $o));
    }

    public function test_required_text_rule(): void
    {
        $this->def(['key' => 'title_en', 'type' => 'text', 'required' => true]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['required', 'string', 'max:1000'], $rules['custom_fields.title_en']);
    }

    public function test_optional_textarea_and_number_and_date_and_boolean(): void
    {
        $this->def(['key' => 'desc', 'type' => 'textarea']);
        $this->def(['key' => 'fees', 'type' => 'number']);
        $this->def(['key' => 'on', 'type' => 'date']);
        $this->def(['key' => 'flag', 'type' => 'boolean']);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['nullable', 'string', 'max:10000'], $rules['custom_fields.desc']);
        $this->assertSame(['nullable', 'numeric'], $rules['custom_fields.fees']);
        $this->assertSame(['nullable', 'date'], $rules['custom_fields.on']);
        $this->assertSame(['nullable', 'boolean'], $rules['custom_fields.flag']);
    }

    public function test_select_uses_in_rule_from_options(): void
    {
        $this->def(['key' => 'pri', 'type' => 'select', 'required' => true,
            'options' => [['value' => 'high', 'label_en' => 'High'], ['value' => 'low', 'label_en' => 'Low']]]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['required', 'string', 'in:high,low'], $rules['custom_fields.pri']);
    }

    public function test_select_with_no_options_does_not_emit_broken_in_rule(): void
    {
        $this->def(['key' => 'empty_sel', 'type' => 'select', 'options' => []]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        // must NOT contain a bare 'in:' that rejects everything
        $this->assertNotContains('in:', $rules['custom_fields.empty_sel']);
        $this->assertSame(['nullable', 'string'], $rules['custom_fields.empty_sel']);
    }

    public function test_multiselect_validates_array_and_each_element(): void
    {
        $this->def(['key' => 'tags', 'type' => 'multiselect',
            'options' => [['value' => 'a', 'label_en' => 'A'], ['value' => 'b', 'label_en' => 'B']]]);
        $rules = (new ServiceFieldValidator())->rulesFor();
        $this->assertSame(['nullable', 'array'], $rules['custom_fields.tags']);
        $this->assertSame(['string', 'in:a,b'], $rules['custom_fields.tags.*']);
    }
}
```

- [ ] **Step 2: Run — expect failure**
```bash
php artisan test tests/Unit/Modules/Services/ServiceFieldValidatorTest.php
```

- [ ] **Step 3: Implement** `app/Services/Services/ServiceFieldValidator.php`:
```php
<?php
namespace App\Services\Services;

use App\Models\ServiceFieldDefinition;

class ServiceFieldValidator
{
    /** @return array<string, array<int, string>> */
    public function rulesFor(): array
    {
        $rules = [];
        foreach (ServiceFieldDefinition::query()->orderBy('sort_order')->orderBy('id')->get() as $def) {
            $rules["custom_fields.{$def->key}"] = $this->rulesForDefinition($def);
            if ($def->type === 'multiselect') {
                $opts = $this->optionValues($def);
                $rules["custom_fields.{$def->key}.*"] = $opts === '' ? ['string'] : ['string', 'in:' . $opts];
            }
        }
        return $rules;
    }

    /** @return array<int, string> */
    private function rulesForDefinition(ServiceFieldDefinition $def): array
    {
        $base = $def->required ? ['required'] : ['nullable'];
        return match ($def->type) {
            'text'        => array_merge($base, ['string', 'max:1000']),
            'textarea'    => array_merge($base, ['string', 'max:10000']),
            'number'      => array_merge($base, ['numeric']),
            'date'        => array_merge($base, ['date']),
            'boolean'     => array_merge($base, ['boolean']),
            'multiselect' => array_merge($base, ['array']),
            'select'      => array_merge($base, $this->selectRule($def)),
            default       => $base,
        };
    }

    /** Guard against a bare `in:` when a select has no options. */
    private function selectRule(ServiceFieldDefinition $def): array
    {
        $opts = $this->optionValues($def);
        return $opts === '' ? ['string'] : ['string', 'in:' . $opts];
    }

    private function optionValues(ServiceFieldDefinition $def): string
    {
        return collect($def->options ?? [])->pluck('value')->filter()->implode(',');
    }
}
```

- [ ] **Step 4: Run — expect PASS**
```bash
php artisan test tests/Unit/Modules/Services/ServiceFieldValidatorTest.php
```

- [ ] **Step 5: Commit**
```bash
[ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT"; exit 1; }
git add app/Services/Services/ServiceFieldValidator.php tests/Unit/Modules/Services/ServiceFieldValidatorTest.php
git commit -m "feat(services): definition-driven ServiceFieldValidator (incl. boolean, multiselect element + empty-option guard)"
```

---

## Task 4: ServiceService (sanitize + type-coerce + persist)

**Files:**
- Create: `app/Services/Services/ServiceService.php`
- Test: `tests/Feature/Services/ServiceServiceTest.php`

**Interfaces:**
- Consumes: `Service`, `ServiceFieldDefinition` (Task 1).
- Produces: `ServiceService::save(array $input, ?Service $service = null): Service`. `$input = ['service_category_id' => ?int, 'custom_fields' => [key=>value]]`. Drops keys not matching a current definition; coerces values by type. `ServiceService::rules(): array` delegates to `ServiceFieldValidator::rulesFor()` and adds `service_category_id => ['nullable','integer','exists:service_categories,id']`.

- [ ] **Step 1: Write the failing test**
```php
<?php
// tests/Feature/Services/ServiceServiceTest.php
namespace Tests\Feature\Services;

use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceService;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases;

class ServiceServiceTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_save_persists_known_fields_drops_unknown_and_coerces_types(): void
    {
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'is_default' => true, 'sort_order' => 10]);
        ServiceFieldDefinition::create(['key' => 'fees', 'label_en' => 'Fees', 'type' => 'number', 'is_default' => true, 'sort_order' => 20]);
        ServiceFieldDefinition::create(['key' => 'free', 'label_en' => 'Free?', 'type' => 'boolean', 'is_default' => false, 'sort_order' => 30]);
        $cat = ServiceCategory::create(['name_en' => 'General', 'sort_order' => 0, 'is_active' => true]);

        $svc = (new ServiceService())->save([
            'service_category_id' => $cat->id,
            'custom_fields' => ['title_en' => '  Passport  ', 'fees' => '500', 'free' => '1', 'evil' => 'x'],
        ]);

        $cf = $svc->fresh()->custom_fields;
        $this->assertSame('Passport', $cf['title_en']);       // trimmed string
        $this->assertSame(500.0, $cf['fees']);                 // numeric coerced
        $this->assertTrue($cf['free']);                        // boolean coerced
        $this->assertArrayNotHasKey('evil', $cf);              // unknown key dropped
        $this->assertSame($cat->id, $svc->service_category_id);
    }

    public function test_rules_include_category_and_field_rules(): void
    {
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        $rules = (new ServiceService())->rules();
        $this->assertArrayHasKey('service_category_id', $rules);
        $this->assertArrayHasKey('custom_fields.title_en', $rules);
    }
}
```

- [ ] **Step 2: Run — expect failure.**

- [ ] **Step 3: Implement** `app/Services/Services/ServiceService.php`:
```php
<?php
namespace App\Services\Services;

use App\Models\Service;
use App\Models\ServiceFieldDefinition;

class ServiceService
{
    public function __construct(private ServiceFieldValidator $validator = new ServiceFieldValidator()) {}

    /** @return array<string, array<int,string>> */
    public function rules(): array
    {
        return array_merge(
            ['service_category_id' => ['nullable', 'integer', 'exists:service_categories,id']],
            $this->validator->rulesFor(),
        );
    }

    public function save(array $input, ?Service $service = null): Service
    {
        $service ??= new Service();
        $service->service_category_id = $input['service_category_id'] ?? null;

        $defs = ServiceFieldDefinition::query()->get()->keyBy('key');
        $clean = [];
        foreach (($input['custom_fields'] ?? []) as $key => $value) {
            if (! $defs->has($key)) {
                continue; // never trust the client: drop values with no matching definition
            }
            $clean[$key] = $this->coerce($defs->get($key)->type, $value);
        }
        $service->custom_fields = $clean;
        $service->is_active = $input['is_active'] ?? $service->is_active ?? true;
        $service->save();

        return $service;
    }

    private function coerce(string $type, mixed $value): mixed
    {
        return match ($type) {
            'number'      => $value === null || $value === '' ? null : (float) $value,
            'boolean'     => (bool) $value,
            'multiselect' => array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== '')),
            'date'        => $value ?: null,
            default       => is_string($value) ? trim($value) : $value,
        };
    }
}
```

- [ ] **Step 4: Run — expect PASS.**

- [ ] **Step 5: Commit**
```bash
[ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT"; exit 1; }
git add app/Services/Services/ServiceService.php tests/Feature/Services/ServiceServiceTest.php
git commit -m "feat(services): ServiceService persistence (sanitize unknown keys, type coercion, rules())"
```

---

## Task 5: Seeding on module install (defaults + samples + examples, enabled-tenant-only)

**Files:**
- Create: `app/Services/Services/ServiceSeeder.php` (pure logic)
- Create: `app/Listeners/SeedServicesDefaultsOnInstall.php` (mirror `app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php` for the event signature, tenant `run()` wrapping, and auto-registration mechanism)
- Test: `tests/Feature/Services/ServiceSeederTest.php`

**Interfaces:**
- Consumes: `ServiceCategory`, `ServiceFieldDefinition`, `Service` (Task 1).
- Produces: `ServiceSeeder::seed(): void` — idempotent, **first-install-guarded** (does nothing if any `service_field_definitions` already exist, so deleted defaults/examples never resurrect on re-toggle). Seeds 9 default field definitions, 3 sample categories, 3 `[Example]` services.

**Default field definitions to seed** (key, type, label_en, label_ne, required, sort_order), all `is_default = true`:
1. `title_en` · text · "Title (English)" · "शीर्षक (अंग्रेजी)" · **required** · 10
2. `title_ne` · text · "Title (Nepali)" · "शीर्षक (नेपाली)" · optional · 20
3. `description_en` · textarea · "Description (English)" · "विवरण (अंग्रेजी)" · optional · 30
4. `description_ne` · textarea · "Description (Nepali)" · "विवरण (नेपाली)" · optional · 40
5. `required_documents_en` · textarea · "Required Documents / Eligibility (English)" · "आवश्यक कागजात / योग्यता (अंग्रेजी)" · optional · 50
6. `required_documents_ne` · textarea · "Required Documents / Eligibility (Nepali)" · "आवश्यक कागजात / योग्यता (नेपाली)" · optional · 60
7. `fees` · number · "Fees / Charges (NPR)" · "शुल्क (रू)" · optional · 70
8. `turnaround_time` · text · "Turnaround time" · "लाग्ने समय" · optional · 80
9. `branches` · text · "Branch(es) that provide the service" · "सेवा प्रदान गर्ने शाखा(हरू)" · optional · 90

> NOTE on "Category": Category is NOT seeded as a field definition — it is the structural `service_category_id` select on the form, sourced from `service_categories`.

**Sample categories** (name_en, name_ne, sort_order): "General Services"/"सामान्य सेवाहरू"/10, "Membership Services"/"सदस्यता सेवाहरू"/20, "Certificate Services"/"प्रमाणपत्र सेवाहरू"/30.

**Example services** (3, `is_example = true`, clearly `[Example]`-prefixed so they're obviously demo data and trivially deletable):
- `[Example] New Membership Registration` — category "Membership Services", fees 500, turnaround "within 2 days", short description.
- `[Example] Certificate Issuance` — category "Certificate Services", fees 200, turnaround "within 1 day".
- `[Example] Document Verification` — category "General Services", fees 0, turnaround "same day".

- [ ] **Step 1: Write the failing test**
```php
<?php
// tests/Feature/Services/ServiceSeederTest.php
namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceSeeder;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases;

class ServiceSeederTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_seed_creates_defaults_samples_and_examples(): void
    {
        (new ServiceSeeder())->seed();

        $this->assertSame(9, ServiceFieldDefinition::count());
        $this->assertDatabaseHas('service_field_definitions', ['key' => 'title_en', 'required' => true, 'is_default' => true]);
        $this->assertDatabaseHas('service_field_definitions', ['key' => 'branches', 'type' => 'text']);
        $this->assertSame(3, ServiceCategory::count());
        $this->assertSame(3, Service::where('is_example', true)->count());
    }

    public function test_seed_is_first_install_guarded_and_does_not_resurrect_deletions(): void
    {
        (new ServiceSeeder())->seed();
        ServiceFieldDefinition::where('key', 'branches')->delete(); // tenant deletes a default
        Service::where('is_example', true)->delete();                // tenant deletes examples

        (new ServiceSeeder())->seed(); // re-run (e.g. module re-toggled)

        $this->assertSame(8, ServiceFieldDefinition::count());       // NOT resurrected
        $this->assertSame(0, Service::where('is_example', true)->count()); // NOT re-created
    }
}
```

- [ ] **Step 2: Run — expect failure.**

- [ ] **Step 3: Implement** `app/Services/Services/ServiceSeeder.php` with the first-install guard:
```php
<?php
namespace App\Services\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;

class ServiceSeeder
{
    public function seed(): void
    {
        if (ServiceFieldDefinition::query()->exists()) {
            return; // first-install guard: never resurrect deleted defaults or duplicate examples
        }

        foreach ($this->defaultDefinitions() as $def) {
            ServiceFieldDefinition::create($def);
        }

        $categories = [];
        foreach ($this->sampleCategories() as $cat) {
            $categories[$cat['name_en']] = ServiceCategory::create($cat);
        }

        foreach ($this->exampleServices() as $ex) {
            Service::create([
                'service_category_id' => $categories[$ex['category']]->id ?? null,
                'custom_fields' => $ex['custom_fields'],
                'is_example' => true,
                'is_active' => true,
                'sort_order' => $ex['sort_order'],
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultDefinitions(): array
    {
        return [
            ['key' => 'title_en', 'label_en' => 'Title (English)', 'label_ne' => 'शीर्षक (अंग्रेजी)', 'type' => 'text', 'required' => true, 'is_default' => true, 'sort_order' => 10],
            ['key' => 'title_ne', 'label_en' => 'Title (Nepali)', 'label_ne' => 'शीर्षक (नेपाली)', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 20],
            ['key' => 'description_en', 'label_en' => 'Description (English)', 'label_ne' => 'विवरण (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 30],
            ['key' => 'description_ne', 'label_en' => 'Description (Nepali)', 'label_ne' => 'विवरण (नेपाली)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 40],
            ['key' => 'required_documents_en', 'label_en' => 'Required Documents / Eligibility (English)', 'label_ne' => 'आवश्यक कागजात / योग्यता (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 50],
            ['key' => 'required_documents_ne', 'label_en' => 'Required Documents / Eligibility (Nepali)', 'label_ne' => 'आवश्यक कागजात / योग्यता (नेपाली)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 60],
            ['key' => 'fees', 'label_en' => 'Fees / Charges (NPR)', 'label_ne' => 'शुल्क (रू)', 'type' => 'number', 'required' => false, 'is_default' => true, 'sort_order' => 70],
            ['key' => 'turnaround_time', 'label_en' => 'Turnaround time', 'label_ne' => 'लाग्ने समय', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 80],
            ['key' => 'branches', 'label_en' => 'Branch(es) that provide the service', 'label_ne' => 'सेवा प्रदान गर्ने शाखा(हरू)', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 90],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function sampleCategories(): array
    {
        return [
            ['name_en' => 'General Services', 'name_ne' => 'सामान्य सेवाहरू', 'sort_order' => 10, 'is_active' => true],
            ['name_en' => 'Membership Services', 'name_ne' => 'सदस्यता सेवाहरू', 'sort_order' => 20, 'is_active' => true],
            ['name_en' => 'Certificate Services', 'name_ne' => 'प्रमाणपत्र सेवाहरू', 'sort_order' => 30, 'is_active' => true],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function exampleServices(): array
    {
        return [
            ['category' => 'Membership Services', 'sort_order' => 10, 'custom_fields' => [
                'title_en' => '[Example] New Membership Registration', 'title_ne' => '[उदाहरण] नयाँ सदस्यता दर्ता',
                'description_en' => 'Sample service — safe to delete. Register as a new member of the organisation.',
                'fees' => 500.0, 'turnaround_time' => 'within 2 days',
            ]],
            ['category' => 'Certificate Services', 'sort_order' => 20, 'custom_fields' => [
                'title_en' => '[Example] Certificate Issuance', 'title_ne' => '[उदाहरण] प्रमाणपत्र जारी',
                'description_en' => 'Sample service — safe to delete. Request issuance of an official certificate.',
                'fees' => 200.0, 'turnaround_time' => 'within 1 day',
            ]],
            ['category' => 'General Services', 'sort_order' => 30, 'custom_fields' => [
                'title_en' => '[Example] Document Verification', 'title_ne' => '[उदाहरण] कागजात प्रमाणीकरण',
                'description_en' => 'Sample service — safe to delete. Verify the authenticity of a submitted document.',
                'fees' => 0.0, 'turnaround_time' => 'same day',
            ]],
        ];
    }
}
```

- [ ] **Step 4: Implement** `app/Listeners/SeedServicesDefaultsOnInstall.php` — open `app/Listeners/SeedBusinessDirectoryDefaultsOnInstall.php` and mirror it exactly: same `handle(ModuleStateChanged $event)` signature, same guard on `$event->moduleKey === 'services' && $event->isInstalled`, same `$event->tenant->run(fn () => (new ServiceSeeder())->seed())` wrapping, and the same auto-registration mechanism (Laravel event auto-discovery — no manual registration if the BD listener isn't manually registered either; if it IS registered in a provider's `$listen`, add `services` there too).

- [ ] **Step 5: Run the seeder test — expect PASS.**
```bash
php artisan test tests/Feature/Services/ServiceSeederTest.php
```

- [ ] **Step 6: Commit**
```bash
[ "$(git branch --show-current)" = "feature/services-module" ] || { echo "ABORT"; exit 1; }
git add app/Services/Services/ServiceSeeder.php app/Listeners/SeedServicesDefaultsOnInstall.php tests/Feature/Services/ServiceSeederTest.php
# if a provider's $listen array was edited, add that provider path too
git commit -m "feat(services): seed defaults+samples+examples on module install (first-install guarded, enabled-tenant-only)"
```

---

## Task 6: Admin — Custom Fields page (Livewire CRUD for field definitions)

**Files:**
- Create: `app/Livewire/Admin/Services/CustomFieldsPage.php`
- Create: `resources/views/livewire/admin/services/custom-fields-page.blade.php`
- Modify: `routes/tenant-web.php` (add `module:services` group + this route, perm `services.fields.manage`)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (add Services nav group with this item)
- Test: `tests/Feature/Admin/Services/CustomFieldsPageTest.php`

**Reference templates to mirror for house style/markup:** `app/Livewire/Admin/Professionals/ProfessionalFieldDefinitionManager.php` + its blade, and `app/Livewire/Admin/BusinessDirectory/FieldsConfig.php` (for `moveUp`/`moveDown` ordering and select-options handling). Use the `InteractsWithToasts` trait + `PermissionHelper::adminCan()` exactly as those components do.

**Behavior:**
- List all `ServiceFieldDefinition` ordered by `sort_order`, `id`.
- Create/edit: `label_en` (required), `label_ne` (nullable), `type` (one of `ServiceFieldDefinition::TYPES`), `required` (bool), and for `select`/`multiselect` a repeatable options editor (`value` + `label_en` + `label_ne`).
- **Stable key:** auto-generate the `key` from `label_en` on create (slug → snake_case, ensure regex `^[a-z][a-z0-9_]*$`, ensure uniqueness by suffixing `_2`, `_3`…). On EDIT, the `key` is read-only/immutable (renaming the label must NOT change the key — verify with a test).
- Delete a definition (any, including defaults). When deleting, also strip that key from existing `services.custom_fields` (mirror Professionals' `JSON_REMOVE` cleanup, or load+resave each affected service).
- Reorder via move up/down (re-spread `sort_order`).
- Guard the whole component with `services.fields.manage`.

- [ ] **Step 1: Write the failing test** (Livewire):
```php
<?php
// tests/Feature/Admin/Services/CustomFieldsPageTest.php
namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\CustomFieldsPage;
use App\Models\ServiceFieldDefinition;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases;
// + whatever admin-auth helper existing admin Livewire tests use (e.g. actingAs an AdminUser with the permission)

class CustomFieldsPageTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_creating_a_field_generates_a_stable_snake_case_key(): void
    {
        $this->actingAsAdminWith('services.fields.manage'); // mirror existing admin test helper

        Livewire::test(CustomFieldsPage::class)
            ->set('form.label_en', 'Office Phone')
            ->set('form.type', 'text')
            ->call('save');

        $def = ServiceFieldDefinition::firstWhere('label_en', 'Office Phone');
        $this->assertNotNull($def);
        $this->assertSame('office_phone', $def->key);
    }

    public function test_renaming_label_does_not_change_key(): void
    {
        $this->actingAsAdminWith('services.fields.manage');
        $def = ServiceFieldDefinition::create(['key' => 'office_phone', 'label_en' => 'Office Phone', 'type' => 'text', 'sort_order' => 10]);

        Livewire::test(CustomFieldsPage::class)
            ->call('edit', $def->id)
            ->set('form.label_en', 'Contact Number')
            ->call('save');

        $this->assertSame('office_phone', $def->fresh()->key); // key immutable
        $this->assertSame('Contact Number', $def->fresh()->label_en);
    }
}
```
> Find the exact admin-auth test helper used by an existing `tests/Feature/Admin/**` Livewire test and reuse it (do not invent `actingAsAdminWith`). Adapt the two tests to that helper.

- [ ] **Step 2: Run — expect failure.**
- [ ] **Step 3: Implement the Livewire component** (mirror the Professionals manager; add the key-generation + immutability logic). Key generation helper:
```php
private function generateKey(string $labelEn): string
{
    $base = preg_replace('/[^a-z0-9]+/', '_', strtolower($labelEn));
    $base = trim($base, '_');
    if ($base === '' || ! preg_match('/^[a-z]/', $base)) {
        $base = 'field_' . $base;
        $base = rtrim($base, '_');
    }
    $key = $base; $i = 2;
    while (ServiceFieldDefinition::where('key', $key)->exists()) {
        $key = $base . '_' . $i++;
    }
    return $key;
}
```
- [ ] **Step 4: Implement the blade view** (design tokens; mirror the BD `fields-config` / Professionals manager markup).
- [ ] **Step 5: Add the route** inside a `Route::middleware('module:services')->prefix('admin/services')->name('admin.services.')->group(...)` block (perm middleware `admin.permission:services.fields.manage`), route name `admin.services.fields`.
- [ ] **Step 6: Add the nav entry** in `AdminNavBuilder` inside `if ($modules['services'] ?? false) { ... }` (Custom Fields item → `admin.services.fields`).
- [ ] **Step 7: Run the test — expect PASS.**
- [ ] **Step 8: Commit** (explicit paths: component, view, routes, nav, test).

---

## Task 7: Admin — Service Categories page (Livewire CRUD)

**Files:**
- Create: `app/Livewire/Admin/Services/CategoriesPage.php` + `resources/views/livewire/admin/services/categories-page.blade.php`
- Modify: `routes/tenant-web.php` (add `admin.services.categories`, perm `services.categories.manage`)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (add Categories nav item)
- Test: `tests/Feature/Admin/Services/CategoriesPageTest.php`

**Reference template:** `app/Livewire/Admin/MembershipTypes/TypeForm.php` (bilingual name + ordering + toasts) — adapt to the simpler `ServiceCategory` fields.

**Behavior:** CRUD `ServiceCategory` (`name_en` required, `name_ne` nullable, `is_active`, `sort_order`). Deleting a category nulls `services.service_category_id` (already enforced by `nullOnDelete` FK — verify). Guard with `services.categories.manage`.

- [ ] **Step 1: Failing test** — create a category via the component, assert it persists; delete a category that has a service, assert the service's `service_category_id` becomes null.
- [ ] **Step 2: Run — expect failure.**
- [ ] **Step 3–4: Implement component + view.**
- [ ] **Step 5–6: Route (`admin.services.categories`) + nav item.**
- [ ] **Step 7: Run — expect PASS.**
- [ ] **Step 8: Commit** (explicit paths).

---

## Task 8: Admin — Add/Edit Service page + Services list (dynamic form, server validation)

**Files:**
- Create: `app/Livewire/Admin/Services/ServicesPage.php` + `resources/views/livewire/admin/services/services-page.blade.php` (list; shows `displayTitle()`, category, `[Example]` badge, active toggle, edit/delete)
- Create: `app/Livewire/Admin/Services/ServiceForm.php` + `resources/views/livewire/admin/services/service-form.blade.php` (add/edit)
- Modify: `routes/tenant-web.php` (`admin.services.index`, `admin.services.create`, `admin.services.edit`; perms `services.view` / `services.manage`)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (Services list as the group's primary item)
- Test: `tests/Feature/Admin/Services/ServiceFormTest.php`

**Reference templates:** `app/Livewire/Admin/Professionals/ProfessionalEdit.php` (building rules from the validator + merging + saving via a service) and `resources/views/components/business-directory/listing-form-fields.blade.php` (switch-on-`type` dynamic rendering with design tokens).

**Behavior (`ServiceForm`):**
- Mount loads all `ServiceFieldDefinition` (ordered) + all active `ServiceCategory` for the Category select; if editing, hydrate `custom_fields` + `service_category_id`.
- Render Category as a `<select>` of categories (optional/nullable — first option "— None —").
- Render every field definition dynamically by `type`:
  - `text`→text input; `textarea`→textarea; `number`→number input; `date`→date input; `boolean`→checkbox/toggle; `select`→single `<select>` from `options`; `multiselect`→multi-checkbox or multi-select from `options`.
- **Server-side validation (the hard requirement):** build rules from `ServiceService::rules()` and run Livewire's `$this->validate($rules)` (Livewire validation runs on the server). Then call `ServiceService::save($validated, $service)`. Because rules come from the definitions, required/type/in-options are all enforced server-side regardless of the frontend.
- Guard with `services.manage`.

- [ ] **Step 1: Write the failing test**
```php
<?php
// tests/Feature/Admin/Services/ServiceFormTest.php
namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\ServiceForm;
use App\Models\Service;
use App\Models\ServiceFieldDefinition;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Traits\RefreshTwoDatabases;

class ServiceFormTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_required_field_is_enforced_server_side(): void
    {
        $this->actingAsAdminWith('services.manage');
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'sort_order' => 10]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', '')
            ->call('save')
            ->assertHasErrors('custom_fields.title_en');

        $this->assertSame(0, Service::count());
    }

    public function test_select_value_outside_options_is_rejected(): void
    {
        $this->actingAsAdminWith('services.manage');
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        ServiceFieldDefinition::create(['key' => 'pri', 'label_en' => 'Priority', 'type' => 'select', 'required' => true,
            'options' => [['value' => 'high', 'label_en' => 'High']], 'sort_order' => 20]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', 'X')
            ->set('custom_fields.pri', 'bogus')
            ->call('save')
            ->assertHasErrors('custom_fields.pri');
    }

    public function test_valid_service_saves(): void
    {
        $this->actingAsAdminWith('services.manage');
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'sort_order' => 10]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', 'Passport Assistance')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Passport Assistance', Service::first()->custom_fields['title_en']);
    }
}
```
> Adapt `actingAsAdminWith` to the real existing admin-test helper.

- [ ] **Step 2: Run — expect failure.**
- [ ] **Step 3–4: Implement `ServiceForm` + view** (dynamic render; rules from `ServiceService::rules()`).
- [ ] **Step 5: Implement `ServicesPage` list + view.**
- [ ] **Step 6: Routes + nav** (index/create/edit; Services as the primary nav item of the group).
- [ ] **Step 7: Run — expect PASS.**
- [ ] **Step 8: Commit** (explicit paths).

---

## Task 9: Full regression, Pint, manual smoke

- [ ] **Step 1: Run the whole Services test set + a broad sweep**
```bash
php artisan test tests/Feature/Services tests/Unit/Modules/Services tests/Feature/Admin/Services
php artisan test  # full suite — confirm no regressions from config/modules.php, AdminNavBuilder, routes edits
```
- [ ] **Step 2: Pint**
```bash
vendor/bin/pint app/Models/Service* app/Services/Services app/Listeners/SeedServicesDefaultsOnInstall.php app/Livewire/Admin/Services
```
- [ ] **Step 3: Manual smoke** (orchestrator/browser-preview agent): enable `services` for a local tenant (superadmin → tenant → modules, or `ModuleStateService::setInstalled`), confirm: seeding ran (9 fields, 3 categories, 3 `[Example]` services), nav shows Services group, all 3 pages load, adding a custom field surfaces it in Add Service, required/in-options validation blocks bad input, deleting a default field removes it from the form.
- [ ] **Step 4: Commit any Pint diffs** (explicit paths).

---

## Self-Review (completed by plan author)

**Spec coverage:**
- Superadmin enable/disable per tenant → Task 2 (manifest + ModuleSectorSeeder; existing superadmin TenantDetail UI + AppStore are automatic). ✅
- Only enabled tenants see Services in admin → `module:services` route middleware (Tasks 6–8) + `AdminNavBuilder` gating. ✅
- Add Service page → Task 8. Service Categories page → Task 7. Custom Fields page → Task 6. ✅
- Default fields (Title en/ne, Description en/ne, Required Docs/Eligibility en/ne, Fees, Turnaround, Branches) seeded + deletable → Task 5 (9 defs, `is_default`, deletable). Category as dynamic structural select → Tasks 5/8. ✅
- Custom fields with type/required/options/stable key/display order → Tasks 1, 6. ✅
- 7 field types → Task 1 enum + Task 3 validator. ✅
- Server-side definition-driven validation (required, type, in-options) → Task 3 validator + Task 4 service + Task 8 Livewire `$this->validate()`. ✅
- Tenant isolation (per category/field/service) → DB-per-tenant (architecture); no `tenant_id`. ✅
- Seeding only for enabled tenants; defaults + sample categories + 2–3 clearly-marked examples; easy to delete; no junk → Task 5 (listener gated on install event; `[Example]` prefix + `is_example` flag; first-install guard). ✅
- Branch = text field, no entity → Task 5 default def `branches` type text. ✅

**Type consistency:** `custom_fields` (JSON, keyed by definition `key`) used consistently across model cast, validator rule keys (`custom_fields.{key}`), `ServiceService::save`, and Livewire `$this->custom_fields`. Field `type` enum identical across migration, model `TYPES`, validator `match`, and form render. ✅
