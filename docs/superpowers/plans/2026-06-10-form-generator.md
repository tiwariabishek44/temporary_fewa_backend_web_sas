# Form Generator Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a tenant-admin `form_generator` module: build custom forms, publish shareable public links, collect anonymous submissions into a no-runtime-DDL store, render/export them as columns derived from the form's fields, and auto-link submissions to members by phone.

**Architecture:** Three tenant tables (`forms`, `form_fields`, `form_submissions`) with answers in a hybrid JSON map + indexed key columns. Admin builder = Livewire + SortableJS (mirrors `App\Livewire\Admin\BusinessDirectory\FieldsConfig`). Public form = server-rendered Blade + plain POST + vanilla JS cascade (mirrors `PublicRemovalRequestController`; public layout has no Alpine/Livewire). Intake/validation/member-link live in services; reporting/export in a query + export class.

**Tech Stack:** Laravel 12, Livewire 3, stancl/tenancy v3, MySQL, Tailwind 4, SortableJS (already bundled in `app.js`), PHPSpreadsheet (already in composer), Sanctum (not used here — no API surface).

**Source spec:** `docs/superpowers/specs/2026-06-10-form-generator-design.md`

**Conventions every task must honor:**
- Verify branch in the same bash invocation as each commit: `[ "$(git branch --show-current)" = "feature/form-generator" ] || exit 1`; stage explicit paths only (never `git add -A`/`.`).
- Tenant admin design tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:`); mirror `app-slider`/`notes`.
- Bilingual: `_en` required, `_ne` optional; render current locale, fall back to `_en`.
- After adding/altering any **tenant** migration, regenerate the schema dump (Task 4) — never hand-edit `database/schema/tenant-schema.sql`.
- No `/api/v1` routes are added → **no** `ApiEndpointDescriptionsSeeder` changes.
- Run tests with the per-worktree test DB (see `feedback_parallel_worktree_testing`).

---

## File Structure (decomposition lock-in)

**Create:**
- `database/migrations/tenant/2026_06_10_120000_create_forms_table.php`
- `database/migrations/tenant/2026_06_10_120001_create_form_fields_table.php`
- `database/migrations/tenant/2026_06_10_120002_create_form_submissions_table.php`
- `database/migrations/tenant/2026_06_10_120003_add_member_match_fk_to_forms_table.php` (circular FK, added after `form_fields` exists)
- `app/Models/Form.php`, `app/Models/FormField.php`, `app/Models/FormSubmission.php`
- `app/Support/Forms/FieldType.php` (enum/catalog: types, default validation, render partial map)
- `app/Services/Forms/FormValidationRuleBuilder.php`
- `app/Services/Forms/FormSubmissionService.php`
- `app/Support/Forms/PhoneMatcher.php` (normalize + member lookup)
- `app/Support/Forms/FormSubmissionsQuery.php`
- `app/Services/Forms/FormSubmissionExport.php`
- `app/Livewire/Admin/Forms/FormsTable.php` (+ view `resources/views/livewire/admin/forms/forms-table.blade.php`)
- `app/Livewire/Admin/Forms/FormBuilder.php` (+ view `.../form-builder.blade.php`)
- `app/Livewire/Admin/Forms/SubmissionsTable.php` (+ view `.../submissions-table.blade.php`)
- `app/Http/Controllers/Web/PublicFormController.php`
- `app/Http/Controllers/Web/FormLocationController.php`
- `app/Http/Controllers/Admin/FormSubmissionExportController.php`
- `app/Http/Requests/Web/PublicFormSubmitRequest.php` (thin; delegates rules to builder)
- `resources/views/public/forms/show.blade.php` + `resources/views/public/forms/partials/field-*.blade.php` (one per type) + `closed.blade.php`
- `resources/js/forms-public.js` (vanilla cascade + file preview; imported by `app.js`)
- Factories: `database/factories/FormFactory.php`, `FormFieldFactory.php`, `FormSubmissionFactory.php`
- Tests under `tests/Feature/Forms/` and `tests/Unit/Forms/`

**Modify:**
- `config/modules.php` (add `form_generator` entry)
- `database/seeders/RolesAndPermissionsSeeder.php` (add 7 permissions)
- `routes/tenant-web.php` (admin group + public group)
- `resources/js/app.js` (import `forms-public.js`)
- tenant admin sidebar nav partial (mirror the `loans`/`medicines` entry — locate during Task 7)
- `database/schema/tenant-schema.sql` (regenerated, not hand-edited)

---

## Phase 1 — Data & registry foundation

### Task 1: Migrations for the three tables

**Files:**
- Create: the four migration files listed above.

- [ ] **Step 1: Write `forms` migration**

`database/migrations/tenant/2026_06_10_120000_create_forms_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title_en');
            $table->string('title_ne')->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();
            // status: draft | published | closed
            $table->string('status', 20)->default('draft')->index();
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->unsignedInteger('max_submissions')->nullable();
            // member_match_field_id FK added in 2026_06_10_120003 (circular dependency)
            $table->unsignedBigInteger('member_match_field_id')->nullable();
            $table->text('success_message_en')->nullable();
            $table->text('success_message_ne')->nullable();
            $table->json('notify_emails')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('created_by')->references('id')->on('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forms');
    }
};
```

- [ ] **Step 2: Write `form_fields` migration**

`...120001_create_form_fields_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('key'); // snake_case, unique per form
            // type: text|textarea|number|email|phone|url|date|select|radio|checkbox|file|location
            $table->string('type', 20);
            $table->string('label_en');
            $table->string('label_ne')->nullable();
            $table->string('placeholder_en')->nullable();
            $table->string('placeholder_ne')->nullable();
            $table->string('help_en')->nullable();
            $table->string('help_ne')->nullable();
            $table->json('options_json')->nullable();     // [{value,label_en,label_ne}]
            $table->json('validation_json')->nullable();   // {required,min,max,regex}
            $table->boolean('is_required')->default(false);
            $table->json('settings_json')->nullable();      // file:{accept,max_kb,multiple} location:{deepest_level}
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['form_id', 'key']);
            $table->index(['form_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_fields');
    }
};
```

- [ ] **Step 3: Write `form_submissions` migration**

`...120002_create_form_submissions_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('respondent_phone')->nullable();
            $table->string('respondent_name')->nullable();
            $table->json('answers');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('submitted_at');
            $table->timestamps();

            $table->foreign('member_id')->references('id')->on('members')->nullOnDelete();
            $table->index(['form_id', 'submitted_at']);
            $table->index(['form_id', 'respondent_phone']);
            $table->index('member_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
    }
};
```

- [ ] **Step 4: Write the circular-FK migration**

`...120003_add_member_match_fk_to_forms_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->foreign('member_match_field_id')->references('id')->on('form_fields')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->dropForeign(['member_match_field_id']);
        });
    }
};
```

- [ ] **Step 5: Run migrations against the test DB and confirm**

Run: `php artisan migrate --path=database/migrations/tenant --database=<tenant-test-conn>` (or the worktree test bootstrap that migrates tenant context). Expected: 4 migrations run, no errors.

Confirm: `php artisan tinker --execute="Schema::connection('tenant')->hasTable('forms') && Schema::connection('tenant')->hasTable('form_fields') && Schema::connection('tenant')->hasTable('form_submissions')"` → all true.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/form-generator" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_06_10_12000*_*.php
git commit -m "feat(form-generator): tenant migrations for forms/fields/submissions"
```

---

### Task 2: Eloquent models

**Files:**
- Create: `app/Models/Form.php`, `FormField.php`, `FormSubmission.php`
- Create: `app/Support/Forms/FieldType.php`
- Test: `tests/Unit/Forms/FormModelTest.php`

- [ ] **Step 1: Write the failing model test**

`tests/Unit/Forms/FormModelTest.php`:

```php
<?php

namespace Tests\Unit\Forms;

use App\Models\Form;
use App\Models\FormField;
use Tests\TenantTestCase; // existing base that boots tenant context — confirm class name

class FormModelTest extends TenantTestCase
{
    public function test_form_has_ordered_fields_and_casts_json(): void
    {
        $form = Form::factory()->create(['notify_emails' => ['a@x.com']]);
        FormField::factory()->for($form)->create(['key' => 'b', 'sort_order' => 20]);
        FormField::factory()->for($form)->create(['key' => 'a', 'sort_order' => 10]);

        $this->assertIsArray($form->fresh()->notify_emails);
        $this->assertSame(['a', 'b'], $form->fresh()->fields->pluck('key')->all());
        $this->assertSame('draft', $form->status);
    }

    public function test_is_accepting_respects_status_and_window(): void
    {
        $open = Form::factory()->create(['status' => 'published']);
        $draft = Form::factory()->create(['status' => 'draft']);
        $closed = Form::factory()->create(['status' => 'published', 'closes_at' => now()->subDay()]);

        $this->assertTrue($open->isAcceptingSubmissions());
        $this->assertFalse($draft->isAcceptingSubmissions());
        $this->assertFalse($closed->isAcceptingSubmissions());
    }
}
```

- [ ] **Step 2: Run, expect fail** — `php artisan test --filter=FormModelTest` → FAIL (class not found).

- [ ] **Step 3: Write `FieldType` catalog**

`app/Support/Forms/FieldType.php`:

```php
<?php

namespace App\Support\Forms;

class FieldType
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER = 'number';
    public const EMAIL = 'email';
    public const PHONE = 'phone';
    public const URL = 'url';
    public const DATE = 'date';
    public const SELECT = 'select';
    public const RADIO = 'radio';
    public const CHECKBOX = 'checkbox';
    public const FILE = 'file';
    public const LOCATION = 'location';

    public const ALL = [
        self::TEXT, self::TEXTAREA, self::NUMBER, self::EMAIL, self::PHONE,
        self::URL, self::DATE, self::SELECT, self::RADIO, self::CHECKBOX,
        self::FILE, self::LOCATION,
    ];

    public const CHOICE = [self::SELECT, self::RADIO, self::CHECKBOX];

    public static function hasOptions(string $type): bool
    {
        return in_array($type, self::CHOICE, true);
    }
}
```

- [ ] **Step 4: Write the three models**

`app/Models/Form.php` (key points — full file):

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Form extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'opens_at' => 'datetime',
        'closes_at' => 'datetime',
        'notify_emails' => 'array',
        'settings' => 'array',
    ];

    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort_order');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isAcceptingSubmissions(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }
        $now = now();
        if ($this->opens_at && $now->lt($this->opens_at)) {
            return false;
        }
        if ($this->closes_at && $now->gte($this->closes_at)) {
            return false;
        }
        if ($this->max_submissions !== null && $this->submissions()->count() >= $this->max_submissions) {
            return false;
        }
        return true;
    }
}
```

`app/Models/FormField.php`:

```php
<?php

namespace App\Models;

use App\Support\Forms\FieldType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormField extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'options_json' => 'array',
        'validation_json' => 'array',
        'settings_json' => 'array',
        'is_required' => 'boolean',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function hasOptions(): bool
    {
        return FieldType::hasOptions($this->type);
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        return ($locale === 'ne' ? $this->label_ne : null) ?: $this->label_en;
    }
}
```

`app/Models/FormSubmission.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormSubmission extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'answers' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
```

- [ ] **Step 5: Write factories** (`FormFactory`, `FormFieldFactory`, `FormSubmissionFactory`) — minimal valid rows. `FormFactory` sets unique `slug`, `title_en`, `status => 'draft'`. `FormFieldFactory` sets `type => 'text'`, unique `key`, `label_en`. `FormSubmissionFactory` sets `answers => []`, `submitted_at => now()`.

- [ ] **Step 6: Run, expect pass** — `php artisan test --filter=FormModelTest` → PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/form-generator" ] || { echo ABORT; exit 1; }
git add app/Models/Form.php app/Models/FormField.php app/Models/FormSubmission.php app/Support/Forms/FieldType.php database/factories/Form*Factory.php tests/Unit/Forms/FormModelTest.php
git commit -m "feat(form-generator): Form/FormField/FormSubmission models + FieldType catalog"
```

---

### Task 3: Module registry entry + permissions

**Files:**
- Modify: `config/modules.php`, `database/seeders/RolesAndPermissionsSeeder.php`
- Test: `tests/Feature/Forms/ModuleRegistrationTest.php`

- [ ] **Step 1: Write failing test** asserting `ModuleRegistry::get('form_generator')` exists with the 7 permissions and `plan_capability` null.

```php
public function test_form_generator_module_is_registered(): void
{
    $module = \App\Support\Modules\ModuleRegistry::get('form_generator');
    $this->assertNotNull($module);
    $this->assertNull($module->planCapability()); // confirm accessor name against ModuleRegistry
    $this->assertContains('form_generator.submissions.export', $module->permissions());
}
```

- [ ] **Step 2: Run, expect fail.**

- [ ] **Step 3: Add the `config/modules.php` entry** exactly as in spec §5.1 (insert near `business_directory`). `plan_capability => null`.

- [ ] **Step 4: Add the 7 permissions** to `RolesAndPermissionsSeeder` in the same style as `loans.*`; assign to the admin/super roles the seeder already grants module perms to.

- [ ] **Step 5: Run, expect pass.** Confirm accessor names (`planCapability()`/`permissions()`) by reading `app/Support/Modules/ModuleRegistry.php` + the `Module` value object; adjust the test to the real API if needed.

- [ ] **Step 6: Commit** (`config/modules.php`, the seeder, the test).

---

### Task 4: Regenerate the tenant schema dump

**Files:** Modify: `database/schema/tenant-schema.sql` (generated).

- [ ] **Step 1:** Run `php artisan tenants:dump-schema` (per `feedback_tenant_schema_dump_no_hand_edit` — regenerate, never hand-edit).
- [ ] **Step 2:** Confirm the new tables appear in the dump: `grep -E "CREATE TABLE \`forms?\`|form_fields|form_submissions" database/schema/tenant-schema.sql`.
- [ ] **Step 3: Commit** the regenerated dump alone: `git add database/schema/tenant-schema.sql && git commit -m "chore(form-generator): regenerate tenant schema dump"`.

---

## Phase 2 — Admin builder (Livewire)

> Mirror `App\Livewire\Admin\BusinessDirectory\FieldsConfig` (drag-drop, modal CRUD, SortableJS via the `reorder()` Livewire method) and the loans admin views for layout/tokens.

### Task 5: FormsTable (list / create / delete / publish-toggle / copy-link)

**Files:**
- Create: `app/Livewire/Admin/Forms/FormsTable.php` + `resources/views/livewire/admin/forms/forms-table.blade.php`
- Test: `tests/Feature/Forms/FormsTableTest.php`

- [ ] **Step 1: Write failing Livewire test** — create a form, assert it lists; call `createForm()` → redirects to builder; `togglePublish($id)` flips `draft↔published`; `delete($id)` soft-deletes. Use `Livewire::actingAs($adminUser, 'admin')->test(FormsTable::class)`.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** `FormsTable` (WithPagination; `$search`; `render()` returns `view(...)->layout('layouts.dashboard')`; methods `createForm`, `togglePublish`, `delete`; expose `publicUrl($form)` using the public route). View: table with status badge, submission count (`withCount('submissions')`), copy-link button (`data-url` + a tiny vanilla copy handler or `wire:click` to flash), action buttons. Permission-gate methods with `$this->authorize(...)` against `form_generator.*`.
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

### Task 6: FormBuilder (meta + field CRUD + drag-drop reorder)

**Files:**
- Create: `app/Livewire/Admin/Forms/FormBuilder.php` + `.../form-builder.blade.php`
- Test: `tests/Feature/Forms/FormBuilderTest.php`

- [ ] **Step 1: Write failing tests** — mount for create saves meta + slug; `addField()` appends with `sort_order` gap of 10 and an auto `key`; editing/removing a field; `reorder([$id3,$id1,$id2])` persists new `sort_order`; choice types require `options_json`; setting `member_match_field_id` only accepts the form's phone fields; saving an invalid (no title) fails validation.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** mirroring `FieldsConfig`: public arrays for the editing buffer, a field modal (`type`, labels, placeholder/help, `options` repeater for choice types, validation toggles, `is_required`, file `accept`/`max_kb`/`multiple`, location `deepest_level`), `reorder(array $orderedIds)` writing `sort_order`, slug generation (unique, collision-safe via suffix). Wire SortableJS exactly as `FieldsConfig` does (the existing `app.js` Sortable import + the `reorder` Livewire dispatch). Validate keys are snake_case + unique per form.
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

### Task 7: Admin routes + nav + permission middleware + smoke test

**Files:**
- Modify: `routes/tenant-web.php`, tenant admin sidebar nav partial.
- Test: `tests/Feature/Forms/AdminRoutesTest.php`

- [ ] **Step 1: Write failing test** — an admin with `form_generator.view` gets 200 on `admin/forms`; without it → 403; with the module disabled for the tenant → 404 (assert `module:form_generator` gating). Mirror an existing loans route test.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** the admin route group (spec §5.2) under `module:form_generator`, each route `->middleware('admin.permission:form_generator.*')`. Add the sidebar nav link mirroring the `loans`/`medicines` entry (label, phosphor icon, visible only when module enabled + permission present).
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit** (routes + nav + test).

**Phase 2 checkpoint:** dispatch a browser-preview agent (Chrome DevTools/Playwright) to load `admin/forms`, create a form with one field of each type, publish it, and screenshot — confirm tokens/layout before moving on.

---

## Phase 3 — Public intake

### Task 8: FormValidationRuleBuilder (unit-tested per field type)

**Files:**
- Create: `app/Services/Forms/FormValidationRuleBuilder.php`
- Test: `tests/Unit/Forms/FormValidationRuleBuilderTest.php`

- [ ] **Step 1: Write failing test** — for a form with one field of each type, assert the built rules array maps `answers.<key>` to the expected Laravel rules:

```php
public function test_builds_rules_for_each_type(): void
{
    $form = Form::factory()->create();
    $email = FormField::factory()->for($form)->create(['key' => 'email', 'type' => 'email', 'is_required' => true]);
    $sel   = FormField::factory()->for($form)->create(['key' => 'sel', 'type' => 'select',
        'options_json' => [['value' => 'a', 'label_en' => 'A'], ['value' => 'b', 'label_en' => 'B']]]);
    $loc   = FormField::factory()->for($form)->create(['key' => 'loc', 'type' => 'location']);

    $rules = app(FormValidationRuleBuilder::class)->build($form->load('fields'));

    $this->assertContains('required', $rules['answers.email']);
    $this->assertContains('email', $rules['answers.email']);
    $this->assertContains('in:a,b', $this->ruleString($rules['answers.sel']));
    $this->assertArrayHasKey('answers.loc.province_id', $rules);
    $this->assertContains('exists:local_levels,id', $this->ruleString($rules['answers.loc.local_level_id']));
}
```

- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** `build(Form $form): array` returning a rules array keyed by `answers.<key>` (and nested `answers.<key>.province_id|district_id|local_level_id` for location, `answers.<key>.*` for checkbox arrays + file multiple). Pull min/max/regex from `validation_json`, options from `options_json`, file mimes/size from `settings_json`. Required → prepend `required`, else `nullable`. Map per the spec §4 table.
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

### Task 9: PhoneMatcher + FormSubmissionService

**Files:**
- Create: `app/Support/Forms/PhoneMatcher.php`, `app/Services/Forms/FormSubmissionService.php`
- Test: `tests/Unit/Forms/PhoneMatcherTest.php`, `tests/Feature/Forms/FormSubmissionServiceTest.php`

- [ ] **Step 1: Write failing PhoneMatcher test** — normalization (`+977 98-1234 5678` → comparable form), unique member match returns member, ambiguous (two members same phone) returns null, no match returns null. Confirm how members store phone (read `Member`/`User` schema) and match on normalized last-N digits.
- [ ] **Step 2: Implement `PhoneMatcher`** (`normalize(string): string`, `matchMember(string $rawPhone): ?Member`).
- [ ] **Step 3: Write failing FormSubmissionService test** — given a published form + validated input, `submit()` stores uploaded files (private `form-uploads`), assembles `answers` (checkbox array, location object, file id), sets `respondent_phone`/`respondent_name`/`member_id` from the member-match field, and creates the row; honeypot-filled input throws/returns a silent-drop signal; over-cap form rejects.
- [ ] **Step 4: Implement `FormSubmissionService::submit(Form $form, array $validated, Request $request): ?FormSubmission`** — orchestrates the 7 steps from spec §7 (honeypot/timing already handled in the request/controller; service does files→answers→member-link→persist→notify). Use `FileUploader` for files; `PhoneMatcher` for linking; queue/swallow notify failures (mirror `PublicRemovalRequestController::notifyAdmins`).
- [ ] **Step 5: Run all Task 9 tests, expect pass.**
- [ ] **Step 6: Commit.**

### Task 10: PublicFormController + Blade partials + dynamic request

**Files:**
- Create: `app/Http/Controllers/Web/PublicFormController.php`, `app/Http/Requests/Web/PublicFormSubmitRequest.php`, `resources/views/public/forms/show.blade.php`, `.../closed.blade.php`, `.../partials/field-{text,textarea,number,email,phone,url,date,select,radio,checkbox,file,location}.blade.php`
- Test: `tests/Feature/Forms/PublicFormTest.php`

- [ ] **Step 1: Write failing feature tests** — `GET /forms/{slug}` for a published form → 200 + renders each field; draft → 404; closed/expired/over-cap → 200 closed view; module disabled → 404. `POST` happy path → row created + redirect with flash; missing required → redirect back with errors; honeypot filled → no row created (silent success redirect); file upload persists a `files` row + id in `answers`; phone matching a member sets `member_id`.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** `PublicFormSubmitRequest` (rules from `FormValidationRuleBuilder` + honeypot field nullable; authorize = form accepting). `PublicFormController@show` (gating → `closed.blade.php` or `abort(404)`), `@submit` (honeypot/timing drop → redirect success without persisting; else `FormSubmissionService::submit` → redirect back with `success_message`). Build `show.blade.php` on `layouts.public` with theme tokens, looping `$form->fields` to the matching partial; embed honeypot + timestamp. One partial per type (location renders 3 dependent `<select>`s seeded with provinces + `data-*` hooks for the cascade).
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

### Task 11: FormLocationController (cascade JSON) + vanilla JS

**Files:**
- Create: `app/Http/Controllers/Web/FormLocationController.php`, `resources/js/forms-public.js`
- Modify: `resources/js/app.js` (import the new module)
- Test: `tests/Feature/Forms/FormLocationTest.php`

- [ ] **Step 1: Write failing test** — `GET /forms/locations/districts?province=1` returns JSON `{items:[{id,name}]}` for that province; `local-levels?district=1` likewise; throttled.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** the controller (read `Province`/`District`/`LocalLevel`, localized name) + routes (public group, `throttle`). Write `forms-public.js`: on province change fetch districts, on district change fetch local-levels, repopulate `<select>`s; file-input preview; no Alpine. Import it from `app.js`. Run `npm run build`.
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit** (controller, routes, JS, built assets if the repo commits them — check `.gitignore`).

**Phase 3 checkpoint:** browser-preview agent submits the public form end-to-end (incl. location cascade + a file) on a real tenant domain and confirms the row + member-link in admin.

---

## Phase 4 — Reporting / export

### Task 12: FormSubmissionsQuery + SubmissionsTable (rendered columns)

**Files:**
- Create: `app/Support/Forms/FormSubmissionsQuery.php`, `app/Livewire/Admin/Forms/SubmissionsTable.php` + view
- Test: `tests/Feature/Forms/SubmissionsTableTest.php`

- [ ] **Step 1: Write failing test** — table renders one column header per field (`label_en`), one row per submission with each answer rendered (checkbox arrays joined, location resolved to names, file as a signed link marker, member-link column shows member name or "—"); search by phone filters rows.
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** `FormSubmissionsQuery` (pagination + phone/name search) and `SubmissionsTable` (columns from `$form->fields`; a `renderAnswer(FormField, $value)` helper resolving each type; file cells → signed URL via the existing signed-file route). Layout/tokens per convention.
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

### Task 13: FormSubmissionExport (CSV + XLSX) + controller

**Files:**
- Create: `app/Services/Forms/FormSubmissionExport.php`, `app/Http/Controllers/Admin/FormSubmissionExportController.php`
- Test: `tests/Feature/Forms/FormSubmissionExportTest.php`

- [ ] **Step 1: Write failing test** — `GET admin/forms/{form}/submissions/export?format=csv` returns a streamed CSV whose header row is the field `label_en`s plus `Submitted At`/`Member`, and one data row per submission with rendered values; `format=xlsx` returns the spreadsheet content-type. Permission `form_generator.submissions.export` required (403 without).
- [ ] **Step 2: Run, expect fail.**
- [ ] **Step 3: Implement** `FormSubmissionExport::rows(Form): iterable` (reuse the `renderAnswer` logic from Task 12 — extract it to a shared `AnswerRenderer` so the table and export stay DRY) and a PHPSpreadsheet writer for xlsx + a streamed CSV. Controller authorizes, picks format, streams. Add the route (Task 7 already declared it; wire the controller).
- [ ] **Step 4: Run, expect pass.**
- [ ] **Step 5: Commit.**

> **DRY note:** extract `renderAnswer()` into `app/Support/Forms/AnswerRenderer.php` during Task 12 and have both `SubmissionsTable` and `FormSubmissionExport` depend on it — do not duplicate per-type rendering.

---

## Phase 5 — Hardening & verification

### Task 14: Spam timing, gating edge cases, full suite

**Files:** Test: `tests/Feature/Forms/HardeningTest.php` + touch-ups.

- [ ] **Step 1:** Add tests: submit faster than the min-time trap → dropped; throttle returns 429 past the limit; `max_submissions` boundary; `opens_at` in the future → closed; unicode/long inputs respected by validation; soft-deleted form 404s publicly.
- [ ] **Step 2:** Implement the min-submit-time trap (hidden timestamp compared server-side) and any missing gates.
- [ ] **Step 3:** Run the **full** module suite: `php artisan test --filter=Forms`. Expected: all green. Record the count.
- [ ] **Step 4: Commit.**

### Task 15: Review + browser verification gate (pre-merge)

- [ ] **Step 1:** Dispatch an **adversarial code-review** agent over the whole diff (`git diff origin/main...feature/form-generator`) — bugs, conventions, token usage, IDOR on file downloads, tenant-scope leaks, member-link false positives. Fix findings.
- [ ] **Step 2:** Dispatch a **browser-preview** agent: on a real tenant, create a form covering all 12 types, publish, submit publicly (with file + location), verify the submission row, member-link, submissions table columns, and CSV/XLSX export open correctly.
- [ ] **Step 3:** Confirm `vendor/bin/pint` clean on changed files.
- [ ] **Step 4:** Final commit / ready-for-PR. Stop at the **merge/deploy gate** and ask the user before opening/merging the PR.

---

## Self-Review (against the spec)

**Spec coverage:** every spec section maps to a task — data model→T1–2/4; registry+RBAC→T3; admin builder→T5–7; field catalog/validation→T2/T8; public render+submit+member-link→T9–11; spam→T14; reporting+export→T12–13; testing→woven per task; phasing→matches §12. No gaps.

**Placeholder scan:** no TBD/TODO; "locate during Task 7" (nav partial) and "confirm class name" (TenantTestCase, ModuleRegistry accessors) are explicit verification steps against real code, not deferred work.

**Type consistency:** `FormValidationRuleBuilder::build(Form): array` (T8) consumed by `PublicFormSubmitRequest` (T10); `FormSubmissionService::submit(Form,array,Request): ?FormSubmission` (T9) called by the controller (T10); `AnswerRenderer` (T12) reused by export (T13); `FieldType` constants (T2) used everywhere. Names consistent across tasks.

**Open risks flagged for executors:** (1) `/forms` public-prefix collision — verify, fall back to `/f`; (2) confirm members' phone column/format before writing `PhoneMatcher`; (3) confirm `TenantTestCase` base + `ModuleRegistry` accessor names; (4) whether built JS assets are committed or gitignored.
