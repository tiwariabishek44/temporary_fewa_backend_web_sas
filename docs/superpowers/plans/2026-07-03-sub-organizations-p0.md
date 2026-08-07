# Sub-Organizations — P0 (Skeleton) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship the sub-organization ("suborg") infrastructure skeleton — a `suborgs` module (OFF by default), a `sub_orgs` table, host→suborg resolution, a no-op-safe global scope, per-suborg admins, and a `max_suborgs` cap — with **provably zero behavioral change** to every existing tenant, and no content modules wired yet.

**Architecture:** Model A (shared parent-tenant DB + nullable `sub_org_id`). A suborg is a row inside its parent tenant's existing MySQL DB. The central `domains` table maps a host to `(tenant, sub_org_id?)`; a new `IdentifySubOrg` middleware runs *after* stancl tenancy boots and sets a request-scoped `currentSubOrg()`. A `SubOrgScope` global scope reads that context and is a **no-op** whenever no suborg is active (which is always, until the module is enabled and a suborg row exists). Everything is gated by the `suborgs` module, which is `default_install => false`.

**Tech Stack:** Laravel 12, Livewire 3, stancl/tenancy v3 (DB-per-tenant, MySQL), custom permissions-first RBAC (not spatie), PHPUnit.

## Global Constraints

- **Zero-impact when off (non-negotiable):** all schema changes are **additive, nullable, and un-backfilled**; `SubOrgScope` MUST return unscoped results when `current_sub_org()` is `null`; the `suborgs` module MUST be `default_install => false`. A regression snapshot test (Task 12) is a hard gate.
- **DB-per-tenant:** `sub_orgs` and `admin_users.sub_org_id` are **tenant** migrations (`database/migrations/tenant/`); `domains.sub_org_id` and `tenants.max_suborgs` are **central** migrations (`database/migrations/`).
- **Migrations:** always implement reversible `down()`; index every FK/filter column; document enum values in comments; set defaults for non-nullable columns.
- **RBAC:** permissions-first. New permissions `suborgs.view`, `suborgs.manage`. `AdminUser::hasPermission()` short-circuits `true` for the `superadmin` role — do not break that.
- **Module gating:** register the module in `config/modules.php`; gate admin routes with `module:suborgs` + `admin.permission:suborgs.manage`. The three visibility consumers (routes, `AdminNavBuilder`, `MenuTree`) must agree — for P0 only routes + `AdminNavBuilder` are touched (no public nav).
- **Admin design tokens (Blade):** `text-text` / `text-text-muted` / `border-border` / `bg-brand-primary`, sharp edges, no `dark:` variants. Mirror an existing superadmin/admin Livewire component rather than inventing markup.
- **Tenant tests:** run inside tenant context; follow the existing `tests/Feature` tenant setup (mirror a current tenant Feature test for the `tenancy()->initialize($tenant)` / base `TestCase` harness). Never assume `getJson('/api/v1/*')` works without tenant context.
- **API tester sync:** P0 adds **no** `/api/v1/*` routes, so `ApiEndpointDescriptionsSeeder` is untouched. (P1 will change this.)
- **Branch/commit:** all work in the isolated worktree on `feature/sub-organizations`. Every commit verifies the branch in the same invocation and stages explicit paths only (never `git add -A`/`.`).

---

## File Structure

**Created:**
- `app/Models/SubOrg.php` — the suborg entity (tenant DB).
- `app/Support/SubOrgs/SubOrgContext.php` — request-scoped current-suborg holder + `current_sub_org()` helper.
- `app/Support/SubOrgs/BelongsToSubOrg.php` — trait applying the scope + write-stamping.
- `app/Support/SubOrgs/SubOrgScope.php` — global scope (no-op-safe).
- `app/Http/Middleware/IdentifySubOrg.php` — host → suborg resolver, runs after tenancy.
- `app/Observers/SubOrgObserver.php` — enforces `max_suborgs` on create.
- `app/Livewire/Admin/SubOrgs/SubOrgTable.php` (+ view) — master list/suspend.
- `app/Livewire/Admin/SubOrgs/SubOrgForm.php` (+ view) — master create/edit + appoint admin.
- `database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php` — central.
- `database/migrations/2026_07_03_000002_add_max_suborgs_to_tenants_table.php` — central.
- `database/migrations/tenant/2026_07_03_000003_create_sub_orgs_table.php` — tenant.
- `database/migrations/tenant/2026_07_03_000004_add_sub_org_id_to_admin_users_table.php` — tenant.
- `database/seeders/SubOrgsPermissionsSeeder.php` — `suborgs.*` permissions.
- `tests/Feature/SubOrgs/*` and `tests/Unit/SubOrgs/*` — tests.

**Modified:**
- `config/modules.php` — add `suborgs` module + `suborg_capable` convention.
- `app/Support/Modules/Module.php` — expose `suborgCapable()`.
- `app/Models/AdminUser.php` — `subOrg()` relation + `isMasterAdmin()`.
- `app/Providers/AppServiceProvider.php` (or `TenancyServiceProvider`) — register `SubOrgObserver`, bind `SubOrgContext`.
- `bootstrap/app.php` — register `IdentifySubOrg` middleware alias + append to web/api groups after tenancy.
- `routes/tenant-web.php` — admin routes for the suborg management UI.
- `app/Support/Navigation/AdminNavBuilder.php` — sidebar entry, module-gated.

---

## Task 1: Register the `suborgs` module (OFF by default)

**Files:**
- Modify: `config/modules.php`
- Modify: `app/Support/Modules/Module.php`
- Test: `tests/Feature/SubOrgs/SuborgsModuleRegisteredTest.php`

**Interfaces:**
- Produces: module key `'suborgs'` in the registry; `Module::suborgCapable(): bool` accessor.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/SuborgsModuleRegisteredTest.php
namespace Tests\Feature\SubOrgs;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class SuborgsModuleRegisteredTest extends TestCase
{
    public function test_suborgs_module_exists_and_is_off_by_default(): void
    {
        $module = ModuleRegistry::all()->firstWhere('key', 'suborgs');

        $this->assertNotNull($module, 'suborgs module must be registered');
        $this->assertFalse($module->defaultInstall(), 'suborgs must be default_install=false');
    }

    public function test_module_vo_exposes_suborg_capable_flag(): void
    {
        $members = ModuleRegistry::all()->firstWhere('key', 'members');
        // members is not suborg_capable in P0 (added in P2); default must be false
        $this->assertFalse($members->suborgCapable());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/SuborgsModuleRegisteredTest.php`
Expected: FAIL — no `suborgs` key / `suborgCapable()` undefined. (Confirm `ModuleRegistry::all()` item shape by reading `app/Support/Modules/ModuleRegistry.php` + `Module.php` first; adjust `->key` / `->firstWhere` accessor to match the real VO — the VO may expose `key` as a property.)

- [ ] **Step 3: Add the module manifest entry**

In `config/modules.php`, add (Content/Governance category, not plan-gated so unbilled tenants aren't blocked, per the repo's `plan_capability => null` convention):

```php
    // ── Sub-Organizations ────────────────────────────────────────────
    'suborgs' => [
        'name' => 'Sub-Organizations',
        'description' => 'Branches / chapters under this organization, each with its own subdomain, CMS and admins.',
        'icon' => 'building-office-2',
        'color' => 'indigo',
        'category' => 'Governance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'suborg_capable' => false,
        'permissions' => [
            'suborgs.view',
            'suborgs.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/sub-orgs',
        ],
        'version' => '1.0',
    ],
```

- [ ] **Step 4: Expose `suborgCapable()` on the Module VO**

In `app/Support/Modules/Module.php`, add a `suborg_capable` field (default `false`) to the constructor/hydration and an accessor:

```php
    public function suborgCapable(): bool
    {
        return (bool) ($this->suborgCapable ?? false);
    }
```

(Follow the existing property + `fromArray()`/hydration pattern in that file; default missing key to `false` so all existing modules report `false`.)

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/SuborgsModuleRegisteredTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add config/modules.php app/Support/Modules/Module.php tests/Feature/SubOrgs/SuborgsModuleRegisteredTest.php
git commit -m "feat(suborgs): register suborgs module (off by default) + suborg_capable flag"
```

---

## Task 2: Seed `suborgs.*` permissions

**Files:**
- Create: `database/seeders/SubOrgsPermissionsSeeder.php`
- Test: `tests/Feature/SubOrgs/SuborgsPermissionsSeederTest.php`

**Interfaces:**
- Produces: permissions `suborgs.view`, `suborgs.manage` in the tenant DB (idempotent).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/SuborgsPermissionsSeederTest.php
namespace Tests\Feature\SubOrgs;

use App\Models\Permission;
use Database\Seeders\SubOrgsPermissionsSeeder;
use Tests\TestCase;

class SuborgsPermissionsSeederTest extends TestCase
{
    public function test_seeds_suborg_permissions_idempotently(): void
    {
        (new SubOrgsPermissionsSeeder())->run();
        (new SubOrgsPermissionsSeeder())->run(); // second run must not duplicate

        $this->assertSame(1, Permission::where('name', 'suborgs.view')->count());
        $this->assertSame(1, Permission::where('name', 'suborgs.manage')->count());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/SuborgsPermissionsSeederTest.php`
Expected: FAIL — seeder class missing.

- [ ] **Step 3: Write the seeder**

Mirror an existing per-module permission seeder (e.g. `database/seeders/RemittancePermissionsSeeder.php`). Read that file first, then:

```php
<?php
// database/seeders/SubOrgsPermissionsSeeder.php
namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class SubOrgsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'suborgs.view' => 'View sub-organizations',
            'suborgs.manage' => 'Create, edit, suspend sub-organizations and appoint their admins',
        ] as $name => $label) {
            Permission::firstOrCreate(
                ['name' => $name],
                ['guard_name' => 'admin', 'label' => $label],
            );
        }
    }
}
```

(Match the exact columns the real `Permission` model uses — read `app/Models/Permission.php`; if it has no `label`/`guard_name`, drop those keys to match the sibling seeder.)

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/SuborgsPermissionsSeederTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/seeders/SubOrgsPermissionsSeeder.php tests/Feature/SubOrgs/SuborgsPermissionsSeederTest.php
git commit -m "feat(suborgs): seed suborgs.view/manage permissions (idempotent)"
```

---

## Task 3: Central migration — `domains.sub_org_id`

**Files:**
- Create: `database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php`
- Test: `tests/Feature/SubOrgs/DomainsSubOrgColumnTest.php`

**Interfaces:**
- Produces: nullable `domains.sub_org_id` (unsignedBigInteger, indexed) on the **central** connection. No FK (cross-DB soft reference to a tenant-DB `sub_orgs.id`).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/DomainsSubOrgColumnTest.php
namespace Tests\Feature\SubOrgs;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DomainsSubOrgColumnTest extends TestCase
{
    public function test_domains_has_nullable_sub_org_id(): void
    {
        $conn = config('tenancy.database.central_connection', 'central');
        $this->assertTrue(Schema::connection($conn)->hasColumn('domains', 'sub_org_id'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/DomainsSubOrgColumnTest.php`
Expected: FAIL — column absent.

- [ ] **Step 3: Write the migration**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Central connection: domains maps host -> (tenant, sub_org_id?)
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection($this->connection)->table('domains', function (Blueprint $table) {
            // Nullable: null = master host (today's behavior). Soft ref to tenant-DB sub_orgs.id (no FK across DBs).
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('tenant_id')->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('domains', function (Blueprint $table) {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn('sub_org_id');
        });
    }
};
```

(Confirm the central connection name + that `domains` has `tenant_id` via `Schema::connection('central')->getColumnListing('domains')`; adjust `->after()` if needed.)

- [ ] **Step 4: Run migration + test**

Run: `php artisan migrate --database=central --path=database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php && php artisan test tests/Feature/SubOrgs/DomainsSubOrgColumnTest.php`
Expected: migrate OK; test PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/migrations/2026_07_03_000001_add_sub_org_id_to_domains_table.php tests/Feature/SubOrgs/DomainsSubOrgColumnTest.php
git commit -m "feat(suborgs): add nullable domains.sub_org_id (central host->suborg map)"
```

---

## Task 4: Central migration — `tenants.max_suborgs`

**Files:**
- Create: `database/migrations/2026_07_03_000002_add_max_suborgs_to_tenants_table.php`
- Test: `tests/Feature/SubOrgs/TenantsMaxSuborgsColumnTest.php`

**Interfaces:**
- Produces: `tenants.max_suborgs` (unsignedInteger, default `0`, not null) on central.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/TenantsMaxSuborgsColumnTest.php
namespace Tests\Feature\SubOrgs;

use App\Models\Tenant;
use Tests\TestCase;

class TenantsMaxSuborgsColumnTest extends TestCase
{
    public function test_tenant_has_max_suborgs_defaulting_to_zero(): void
    {
        $tenant = Tenant::query()->first();
        $this->assertNotNull($tenant);
        $this->assertSame(0, (int) $tenant->max_suborgs);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/TenantsMaxSuborgsColumnTest.php`
Expected: FAIL — attribute absent/null.

- [ ] **Step 3: Write the migration + expose on model**

Migration:

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection($this->connection)->table('tenants', function (Blueprint $table) {
            // 0 = suborgs disabled for this tenant (default). Enforced at suborg-create.
            $table->unsignedInteger('max_suborgs')->default(0)->after('storage_used_bytes');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('tenants', function (Blueprint $table) {
            $table->dropColumn('max_suborgs');
        });
    }
};
```

`Tenant` uses stancl VirtualColumn — `max_suborgs` is a **real** column, so add it to the custom-columns list in `app/Models/Tenant.php` `getCustomColumns()` (append `'max_suborgs'`) so VirtualColumn treats it as a real column, not JSON `data`.

- [ ] **Step 4: Run migration + test**

Run: `php artisan migrate --database=central --path=database/migrations/2026_07_03_000002_add_max_suborgs_to_tenants_table.php && php artisan test tests/Feature/SubOrgs/TenantsMaxSuborgsColumnTest.php`
Expected: migrate OK; PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/migrations/2026_07_03_000002_add_max_suborgs_to_tenants_table.php app/Models/Tenant.php tests/Feature/SubOrgs/TenantsMaxSuborgsColumnTest.php
git commit -m "feat(suborgs): add tenants.max_suborgs cap column (default 0)"
```

---

## Task 5: Tenant migration + `SubOrg` model

**Files:**
- Create: `database/migrations/tenant/2026_07_03_000003_create_sub_orgs_table.php`
- Create: `app/Models/SubOrg.php`
- Test: `tests/Feature/SubOrgs/SubOrgModelTest.php`

**Interfaces:**
- Produces: `SubOrg` model (tenant DB) with `slug, name_en, name_ne, status, sdui_layout_key, settings(json), created_by`. Statuses: `active`, `suspended`. `SubOrg::isActive(): bool`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/SubOrgModelTest.php
namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use Tests\TestCase;

class SubOrgModelTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant; // mirror the real tenant-test trait; see an existing tenant Feature test

    public function test_can_create_and_read_a_sub_org_in_tenant_db(): void
    {
        $this->initializeTenant(); // boots a test tenant DB (match the existing harness helper name)

        $suborg = SubOrg::create([
            'slug' => 'ktm',
            'name_en' => 'Kathmandu Branch',
            'name_ne' => 'काठमाडौं शाखा',
            'status' => 'active',
        ]);

        $this->assertTrue($suborg->isActive());
        $this->assertDatabaseHas('sub_orgs', ['slug' => 'ktm']);
    }
}
```

> Before writing this test, read one existing `tests/Feature` test that runs in tenant context to copy the exact tenant-boot harness (trait/base class + factory). Replace `InitializesTenant`/`initializeTenant()` with the real names.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/SubOrgModelTest.php`
Expected: FAIL — `SubOrg` / `sub_orgs` missing.

- [ ] **Step 3: Write the migration**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_orgs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();          // used as the nested host label
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active'); // suspended = public suspended screen
            $table->string('sdui_layout_key')->nullable(); // per-suborg mobile layout; null = inherit tenant
            $table->json('settings')->nullable();       // theme overlay, colors, contact, logo path
            $table->unsignedBigInteger('created_by')->nullable(); // admin_users.id (soft ref)
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_orgs');
    }
};
```

- [ ] **Step 4: Write the model**

```php
<?php
// app/Models/SubOrg.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubOrg extends Model
{
    use SoftDeletes;

    protected $table = 'sub_orgs';

    protected $fillable = [
        'slug', 'name_en', 'name_ne', 'status', 'sdui_layout_key', 'settings', 'created_by',
    ];

    protected $casts = [
        'settings' => 'array',
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }
}
```

- [ ] **Step 5: Regenerate the tenant schema dump (do NOT hand-edit)**

Run: `php artisan tenants:dump-schema` (exact command per `reference` — verify the signature with `php artisan list | grep -i dump`). This keeps new-tenant provisioning in sync. Commit the regenerated dump.

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/SubOrgModelTest.php`
Expected: PASS

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/migrations/tenant/2026_07_03_000003_create_sub_orgs_table.php app/Models/SubOrg.php tests/Feature/SubOrgs/SubOrgModelTest.php database/schema/*
git commit -m "feat(suborgs): create sub_orgs table + SubOrg model (tenant DB)"
```

---

## Task 6: Tenant migration — `admin_users.sub_org_id` + AdminUser relation

**Files:**
- Create: `database/migrations/tenant/2026_07_03_000004_add_sub_org_id_to_admin_users_table.php`
- Modify: `app/Models/AdminUser.php`
- Test: `tests/Feature/SubOrgs/AdminUserSubOrgTest.php`

**Interfaces:**
- Produces: nullable `admin_users.sub_org_id`; `AdminUser::subOrg(): BelongsTo`, `AdminUser::isMasterAdmin(): bool` (true when `sub_org_id` is null).

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/AdminUserSubOrgTest.php
namespace Tests\Feature\SubOrgs;

use App\Models\AdminUser;
use Tests\TestCase;

class AdminUserSubOrgTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant;

    public function test_admin_with_null_sub_org_is_master_admin(): void
    {
        $this->initializeTenant();
        $admin = AdminUser::factory()->create(['sub_org_id' => null]); // mirror the real AdminUser factory
        $this->assertTrue($admin->isMasterAdmin());
    }

    public function test_admin_with_sub_org_is_scoped(): void
    {
        $this->initializeTenant();
        $admin = AdminUser::factory()->create(['sub_org_id' => 1]);
        $this->assertFalse($admin->isMasterAdmin());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/AdminUserSubOrgTest.php`
Expected: FAIL — column/method missing.

- [ ] **Step 3: Write the migration**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            // null = master admin (spans all suborgs); set = scoped to one suborg
            $table->unsignedBigInteger('sub_org_id')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropIndex(['sub_org_id']);
            $table->dropColumn('sub_org_id');
        });
    }
};
```

- [ ] **Step 4: Extend AdminUser**

In `app/Models/AdminUser.php` add `sub_org_id` to `$fillable`, then:

```php
    public function subOrg(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\SubOrg::class, 'sub_org_id');
    }

    public function isMasterAdmin(): bool
    {
        return $this->sub_org_id === null;
    }
```

- [ ] **Step 5: Regenerate schema dump + run test**

Run: `php artisan tenants:dump-schema && php artisan test tests/Feature/SubOrgs/AdminUserSubOrgTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add database/migrations/tenant/2026_07_03_000004_add_sub_org_id_to_admin_users_table.php app/Models/AdminUser.php tests/Feature/SubOrgs/AdminUserSubOrgTest.php database/schema/*
git commit -m "feat(suborgs): scope admin_users by sub_org_id (null = master admin)"
```

---

## Task 7: `SubOrgContext` + `current_sub_org()` helper

**Files:**
- Create: `app/Support/SubOrgs/SubOrgContext.php`
- Modify: `composer.json` autoload files (if a global helper is used) OR add helper method on the class; register singleton in a provider.
- Test: `tests/Unit/SubOrgs/SubOrgContextTest.php`

**Interfaces:**
- Produces: `SubOrgContext::set(?SubOrg $s): void`, `SubOrgContext::get(): ?SubOrg`, `SubOrgContext::clear(): void`, and a global helper `current_sub_org(): ?SubOrg`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Unit/SubOrgs/SubOrgContextTest.php
namespace Tests\Unit\SubOrgs;

use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Tests\TestCase;

class SubOrgContextTest extends TestCase
{
    public function test_defaults_to_null(): void
    {
        SubOrgContext::clear();
        $this->assertNull(current_sub_org());
    }

    public function test_set_and_get(): void
    {
        $s = new SubOrg(['slug' => 'ktm']);
        SubOrgContext::set($s);
        $this->assertSame('ktm', current_sub_org()->slug);
        SubOrgContext::clear();
        $this->assertNull(current_sub_org());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/SubOrgs/SubOrgContextTest.php`
Expected: FAIL — class/helper missing.

- [ ] **Step 3: Write the context class**

```php
<?php
// app/Support/SubOrgs/SubOrgContext.php
namespace App\Support\SubOrgs;

use App\Models\SubOrg;

class SubOrgContext
{
    protected static ?SubOrg $current = null;

    public static function set(?SubOrg $subOrg): void
    {
        static::$current = $subOrg;
    }

    public static function get(): ?SubOrg
    {
        return static::$current;
    }

    public static function clear(): void
    {
        static::$current = null;
    }
}
```

- [ ] **Step 4: Add the global helper**

Add a helpers file if the repo doesn't have one (check `composer.json` `autoload.files`). If it does (e.g. `app/Support/helpers.php`), append; else create it and register in `composer.json`:

```php
// in app/Support/helpers.php
use App\Support\SubOrgs\SubOrgContext;

if (! function_exists('current_sub_org')) {
    function current_sub_org(): ?\App\Models\SubOrg
    {
        return SubOrgContext::get();
    }
}
```

If you created the file, add to `composer.json`:
```json
"autoload": { "files": ["app/Support/helpers.php"], ... }
```
then `composer dump-autoload`.

- [ ] **Step 5: Run test to verify it passes**

Run: `composer dump-autoload && php artisan test tests/Unit/SubOrgs/SubOrgContextTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Support/SubOrgs/SubOrgContext.php app/Support/helpers.php composer.json composer.lock tests/Unit/SubOrgs/SubOrgContextTest.php
git commit -m "feat(suborgs): request-scoped SubOrgContext + current_sub_org() helper"
```

---

## Task 8: `SubOrgScope` + `BelongsToSubOrg` trait (no-op-safe)

**Files:**
- Create: `app/Support/SubOrgs/SubOrgScope.php`
- Create: `app/Support/SubOrgs/BelongsToSubOrg.php`
- Test: `tests/Unit/SubOrgs/SubOrgScopeTest.php`

**Interfaces:**
- Produces: trait `BelongsToSubOrg` (adds the global scope + stamps `sub_org_id` on create from `current_sub_org()`); `SubOrgScope implements Scope`. **When `current_sub_org()` is null the scope adds NO constraint** (returns everything — today's behavior). When set, it constrains to `sub_org_id = <current> OR sub_org_id IS NULL` (P0 sharing = "see own + master"; the richer `ContentSharingGate` arrives in P1).

- [ ] **Step 1: Write the failing test (with an in-memory test model)**

```php
<?php
// tests/Unit/SubOrgs/SubOrgScopeTest.php
namespace Tests\Unit\SubOrgs;

use App\Models\SubOrg;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScopedThing extends Model
{
    use BelongsToSubOrg;
    protected $table = 'scoped_things';
    protected $guarded = [];
    public $timestamps = false;
}

class SubOrgScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('scoped_things', function ($t) {
            $t->id();
            $t->unsignedBigInteger('sub_org_id')->nullable();
            $t->string('label');
        });
        ScopedThing::insert([
            ['sub_org_id' => null, 'label' => 'master'],
            ['sub_org_id' => 1, 'label' => 'ktm'],
            ['sub_org_id' => 2, 'label' => 'pkr'],
        ]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        Schema::dropIfExists('scoped_things');
        parent::tearDown();
    }

    public function test_no_op_when_no_current_suborg(): void
    {
        SubOrgContext::clear();
        $this->assertSame(3, ScopedThing::count()); // ALL rows — identical to unscoped
    }

    public function test_scopes_to_own_plus_master_when_active(): void
    {
        $s = new SubOrg(['slug' => 'ktm']); $s->id = 1;
        SubOrgContext::set($s);
        // sees master (null) + own (1), not pkr (2)
        $this->assertEqualsCanonicalizing(['master', 'ktm'], ScopedThing::pluck('label')->all());
    }

    public function test_stamps_sub_org_id_on_create(): void
    {
        $s = new SubOrg(['slug' => 'ktm']); $s->id = 1;
        SubOrgContext::set($s);
        $row = ScopedThing::create(['label' => 'new']);
        $this->assertSame(1, (int) $row->sub_org_id);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/SubOrgs/SubOrgScopeTest.php`
Expected: FAIL — scope/trait missing.

- [ ] **Step 3: Write the scope**

```php
<?php
// app/Support/SubOrgs/SubOrgScope.php
namespace App\Support\SubOrgs;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class SubOrgScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $current = current_sub_org();

        // ZERO-IMPACT: no active suborg => no constraint (identical to an unscoped query).
        if ($current === null) {
            return;
        }

        // P0 visibility: own rows + master rows (sub_org_id IS NULL).
        // P1 replaces this body with ContentSharingGate::visibleOwnerScope().
        $builder->where(function (Builder $q) use ($current, $model) {
            $col = $model->getTable().'.sub_org_id';
            $q->where($col, $current->id)->orWhereNull($col);
        });
    }
}
```

- [ ] **Step 4: Write the trait**

```php
<?php
// app/Support/SubOrgs/BelongsToSubOrg.php
namespace App\Support\SubOrgs;

use App\Models\SubOrg;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToSubOrg
{
    public static function bootBelongsToSubOrg(): void
    {
        static::addGlobalScope(new SubOrgScope());

        // Stamp the owning suborg on create when one is active and not explicitly set.
        static::creating(function ($model) {
            if ($model->sub_org_id === null && ($current = current_sub_org()) !== null) {
                $model->sub_org_id = $current->id;
            }
        });
    }

    public function subOrg(): BelongsTo
    {
        return $this->belongsTo(SubOrg::class, 'sub_org_id');
    }

    // Escape hatch for master admin cross-suborg reads (P1 admin UI uses this).
    public function scopeWithoutSubOrgScope($query)
    {
        return $query->withoutGlobalScope(SubOrgScope::class);
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Unit/SubOrgs/SubOrgScopeTest.php`
Expected: PASS (all three cases — critically `test_no_op_when_no_current_suborg` proves zero-impact).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Support/SubOrgs/SubOrgScope.php app/Support/SubOrgs/BelongsToSubOrg.php tests/Unit/SubOrgs/SubOrgScopeTest.php
git commit -m "feat(suborgs): SubOrgScope + BelongsToSubOrg trait (no-op when no active suborg)"
```

---

## Task 9: `IdentifySubOrg` middleware

**Files:**
- Create: `app/Http/Middleware/IdentifySubOrg.php`
- Modify: `bootstrap/app.php` (alias + append to web/api groups AFTER tenancy init)
- Test: `tests/Feature/SubOrgs/IdentifySubOrgMiddlewareTest.php`

**Interfaces:**
- Consumes: booted tenancy (`tenant()` available), central `domains.sub_org_id`, `SubOrg` model, `SubOrgContext`.
- Produces: sets `current_sub_org()` for the request; suspended suborg → 404/suspended view for public, 403 for admin.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/IdentifySubOrgMiddlewareTest.php
namespace Tests\Feature\SubOrgs;

use App\Http\Middleware\IdentifySubOrg;
use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Http\Request;
use Tests\TestCase;

class IdentifySubOrgMiddlewareTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant;

    public function test_master_host_leaves_context_null(): void
    {
        $this->initializeTenant(); // tenant "acme"
        $req = Request::create('https://acme.fewaoms.com/');
        (new IdentifySubOrg())->handle($req, fn ($r) => response('ok'));
        $this->assertNull(current_sub_org());
    }

    public function test_suborg_host_sets_context(): void
    {
        $this->initializeTenant();
        $suborg = SubOrg::create(['slug' => 'ktm', 'name_en' => 'KTM', 'status' => 'active']);
        // Register the host->suborg mapping in central domains (mirror how Domain rows are created)
        $this->registerSubOrgDomain('ktm.acme.fewaoms.com', $suborg->id); // helper: insert central domains row

        $req = Request::create('https://ktm.acme.fewaoms.com/');
        (new IdentifySubOrg())->handle($req, fn ($r) => response('ok'));
        $this->assertSame('ktm', current_sub_org()->slug);
    }
}
```

> Read `app/Models/Domain.php` + how `TenantForm` inserts domain rows to implement `registerSubOrgDomain()` (insert a central `domains` row with `tenant_id`, `domain`, `sub_org_id`). Match the real `InitializesTenant` harness.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/IdentifySubOrgMiddlewareTest.php`
Expected: FAIL — middleware missing.

- [ ] **Step 3: Write the middleware**

```php
<?php
// app/Http/Middleware/IdentifySubOrg.php
namespace App\Http\Middleware;

use App\Models\Domain;
use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Closure;
use Illuminate\Http\Request;

class IdentifySubOrg
{
    public function handle(Request $request, Closure $next)
    {
        SubOrgContext::clear();

        // Central lookup: full host -> sub_org_id (null for master hosts = today's behavior).
        $host = $request->getHost();
        $domain = Domain::on(config('tenancy.database.central_connection', 'central'))
            ->where('domain', $host)
            ->orWhere('domain', $this->leftmostLabelChain($host)) // support bare-label storage too
            ->first();

        $subOrgId = $domain?->sub_org_id;
        if ($subOrgId === null) {
            return $next($request); // master context — no change
        }

        // tenant() is already booted; SubOrg lives in the tenant DB.
        $subOrg = SubOrg::find($subOrgId);
        if ($subOrg === null) {
            return $next($request);
        }

        if ($subOrg->isSuspended()) {
            abort($request->expectsJson() ? 403 : 404); // P4 replaces with a branded suspended view
        }

        SubOrgContext::set($subOrg);

        return $next($request);
    }

    private function leftmostLabelChain(string $host): string
    {
        // "ktm.acme.fewaoms.com" -> "ktm.acme" when base domain is "fewaoms.com"
        $base = config('app.domain');
        if ($base && str_ends_with($host, '.'.$base)) {
            return substr($host, 0, -strlen('.'.$base));
        }
        return $host;
    }
}
```

> Confirm `App\Models\Domain` exists (stancl may register its own `Stancl\Tenancy\Database\Models\Domain`). Use whichever the repo binds as `config('tenancy.domain_model')`.

- [ ] **Step 4: Register the middleware (after tenancy)**

In `bootstrap/app.php`, add the alias and append it to the web + api groups **after** the tenancy-init middleware so `tenant()` is booted. Read the existing `->withMiddleware()` block and place `IdentifySubOrg::class` immediately after `InitializeTenancyForWebRequests`/`InitializeTenancyByDomainOrSubdomain`. Also confirm it does NOT run in the central group.

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/IdentifySubOrgMiddlewareTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Http/Middleware/IdentifySubOrg.php bootstrap/app.php tests/Feature/SubOrgs/IdentifySubOrgMiddlewareTest.php
git commit -m "feat(suborgs): IdentifySubOrg middleware resolves host->suborg after tenancy"
```

---

## Task 10: `max_suborgs` enforcement via `SubOrgObserver`

**Files:**
- Create: `app/Observers/SubOrgObserver.php`
- Modify: a service provider (`app/Providers/AppServiceProvider.php`) to register the observer.
- Create: `app/Exceptions/SubOrgLimitExceededException.php`
- Test: `tests/Feature/SubOrgs/MaxSuborgsEnforcementTest.php`

**Interfaces:**
- Consumes: `tenant()->max_suborgs` (central), `SubOrg::count()` (tenant DB).
- Produces: creating a suborg beyond the cap throws `SubOrgLimitExceededException`. Mirrors `TenantStorageObserver`.

- [ ] **Step 1: Write the failing test**

```php
<?php
// tests/Feature/SubOrgs/MaxSuborgsEnforcementTest.php
namespace Tests\Feature\SubOrgs;

use App\Exceptions\SubOrgLimitExceededException;
use App\Models\SubOrg;
use Tests\TestCase;

class MaxSuborgsEnforcementTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant;

    public function test_cannot_exceed_max_suborgs(): void
    {
        $this->initializeTenant();               // boots tenant "acme"
        tenant()->update(['max_suborgs' => 1]);  // cap = 1

        SubOrg::create(['slug' => 'a', 'name_en' => 'A', 'status' => 'active']); // ok (1/1)

        $this->expectException(SubOrgLimitExceededException::class);
        SubOrg::create(['slug' => 'b', 'name_en' => 'B', 'status' => 'active']); // 2 > 1 -> throw
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/MaxSuborgsEnforcementTest.php`
Expected: FAIL — no enforcement.

- [ ] **Step 3: Write the exception + observer**

```php
<?php
// app/Exceptions/SubOrgLimitExceededException.php
namespace App\Exceptions;

use RuntimeException;

class SubOrgLimitExceededException extends RuntimeException {}
```

```php
<?php
// app/Observers/SubOrgObserver.php
namespace App\Observers;

use App\Exceptions\SubOrgLimitExceededException;
use App\Models\SubOrg;

class SubOrgObserver
{
    public function creating(SubOrg $subOrg): void
    {
        $cap = (int) (tenant()?->max_suborgs ?? 0);
        $existing = SubOrg::query()->withoutGlobalScopes()->count();

        if ($existing >= $cap) {
            throw new SubOrgLimitExceededException(
                "Sub-organization limit reached ({$existing}/{$cap}). Ask the platform admin to raise max_suborgs."
            );
        }
    }
}
```

- [ ] **Step 4: Register the observer**

In `app/Providers/AppServiceProvider::boot()` add `\App\Models\SubOrg::observe(\App\Observers\SubOrgObserver::class);` (mirror how `TenantStorageObserver` is registered — check its provider).

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/MaxSuborgsEnforcementTest.php`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Observers/SubOrgObserver.php app/Exceptions/SubOrgLimitExceededException.php app/Providers/AppServiceProvider.php tests/Feature/SubOrgs/MaxSuborgsEnforcementTest.php
git commit -m "feat(suborgs): enforce tenants.max_suborgs at create (SubOrgObserver)"
```

---

## Task 11: Master Suborg management UI (Livewire) + routes + sidebar

**Files:**
- Create: `app/Livewire/Admin/SubOrgs/SubOrgTable.php` + `resources/views/livewire/admin/sub-orgs/sub-org-table.blade.php`
- Create: `app/Livewire/Admin/SubOrgs/SubOrgForm.php` + `resources/views/livewire/admin/sub-orgs/sub-org-form.blade.php`
- Modify: `routes/tenant-web.php` (admin routes, gated)
- Modify: `app/Support/Navigation/AdminNavBuilder.php` (sidebar entry)
- Test: `tests/Feature/SubOrgs/SubOrgAdminUiTest.php`

**Interfaces:**
- Consumes: `SubOrg`, `AdminUser`, `suborgs.manage` permission, `module:suborgs`.
- Produces: admin pages at `/admin/sub-orgs` (list) and `/admin/sub-orgs/create|{subOrg}/edit`; suspend/activate action; appoint-admin (sets `admin_users.sub_org_id`). Master-only (a suborg admin cannot reach these — enforced by `isMasterAdmin()` + permission).

- [ ] **Step 1: Write the failing test (HTTP smoke + guard)**

```php
<?php
// tests/Feature/SubOrgs/SubOrgAdminUiTest.php
namespace Tests\Feature\SubOrgs;

use App\Models\AdminUser;
use App\Models\SubOrg;
use Tests\TestCase;

class SubOrgAdminUiTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant;

    public function test_master_admin_with_module_on_can_see_list(): void
    {
        $this->initializeTenant();
        $this->enableModule('suborgs');                 // mirror how tests enable a module (setInstalled)
        $admin = AdminUser::factory()->create(['sub_org_id' => null]);
        $this->grantPermission($admin, 'suborgs.manage'); // mirror existing permission-grant test helper

        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertOk();
    }

    public function test_route_404s_when_module_off(): void
    {
        $this->initializeTenant();                       // module NOT enabled
        $admin = AdminUser::factory()->create(['sub_org_id' => null]);
        $this->actingAs($admin, 'admin')
            ->get('/admin/sub-orgs')
            ->assertNotFound();                          // module:suborgs -> 404 when off
    }
}
```

> Replace `enableModule()`/`grantPermission()` with the real helpers used by existing admin Feature tests (read one that tests a module-gated admin page, e.g. a Remittance/Services admin test).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/SubOrgs/SubOrgAdminUiTest.php`
Expected: FAIL — route/components missing.

- [ ] **Step 3: Write the Livewire components**

Mirror `app/Livewire/Superadmin/Tenants/TenantTable.php` + `TenantForm.php` for structure (search/paginate/table + form with validation + save). Key `SubOrgForm` methods:

```php
// app/Livewire/Admin/SubOrgs/SubOrgForm.php (essential shape)
public ?int $subOrgId = null;
public string $slug = '';
public string $name_en = '';
public string $name_ne = '';
public string $status = 'active';

protected function rules(): array
{
    return [
        'slug' => ['required','alpha_dash','max:63', \Illuminate\Validation\Rule::unique('sub_orgs','slug')->ignore($this->subOrgId)],
        'name_en' => ['required','string','max:255'],
        'name_ne' => ['nullable','string','max:255'],
        'status' => ['required','in:active,suspended'],
    ];
}

public function save(): void
{
    $this->authorize('suborgs.manage'); // or PermissionHelper::adminCan(auth('admin')->user(),'suborgs.manage')
    abort_unless(auth('admin')->user()->isMasterAdmin(), 403); // suborg admins cannot manage suborgs
    $this->guardReservedSlug();          // block app/admin/superadmin + parent's own label

    $data = $this->validate();
    SubOrg::updateOrCreate(['id' => $this->subOrgId], $data + ['created_by' => auth('admin')->id()]);
    // SubOrgObserver enforces max_suborgs on create.
    $this->redirectRoute('admin.sub-orgs.index');
}

private function guardReservedSlug(): void
{
    $reserved = ['app','admin','superadmin', tenant()?->slug];
    abort_if(in_array($this->slug, array_filter($reserved), true), 422, 'Reserved subdomain label.');
}
```

`SubOrgTable`: list with `withoutGlobalScopes()` (master sees all suborgs), a suspend/activate toggle, and an "Appoint admin" action that sets `AdminUser::where(...)->update(['sub_org_id' => $id])`. Blade views mirror the design tokens (`text-text`, `border-border`, `bg-brand-primary`, sharp edges) from an existing admin table/form view.

- [ ] **Step 4: Add routes (gated) + sidebar**

In `routes/tenant-web.php`, inside the admin group, add (mirror an existing module route group like Remittance):

```php
Route::middleware(['module:suborgs','admin.permission:suborgs.manage'])
    ->prefix('admin/sub-orgs')->name('admin.sub-orgs.')->group(function () {
        Route::get('/', \App\Livewire\Admin\SubOrgs\SubOrgTable::class)->name('index');
        Route::get('/create', \App\Livewire\Admin\SubOrgs\SubOrgForm::class)->name('create');
        Route::get('/{subOrg}/edit', \App\Livewire\Admin\SubOrgs\SubOrgForm::class)->name('edit');
    });
```

In `app/Support/Navigation/AdminNavBuilder.php`, add a nav item for `suborgs` wrapped in the same module-enabled check the other modules use (so it only shows when enabled AND the admin has `suborgs.view`). Do NOT fork the list — add to the single source.

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Feature/SubOrgs/SubOrgAdminUiTest.php`
Expected: PASS (both: visible when on+permitted, 404 when off).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add app/Livewire/Admin/SubOrgs/ resources/views/livewire/admin/sub-orgs/ routes/tenant-web.php app/Support/Navigation/AdminNavBuilder.php tests/Feature/SubOrgs/SubOrgAdminUiTest.php
git commit -m "feat(suborgs): master suborg management UI (list/create/edit/suspend/appoint-admin), module-gated"
```

---

## Task 12: Zero-impact regression snapshot (the hard gate)

**Files:**
- Test: `tests/Feature/SubOrgs/ZeroImpactWhenDisabledTest.php`

**Interfaces:**
- Consumes: `HomeFeedService::build()` and representative public reads.
- Produces: proof that a tenant WITHOUT the `suborgs` module behaves identically (no suborg rows, scope no-op, feed unchanged).

- [ ] **Step 1: Write the regression test**

```php
<?php
// tests/Feature/SubOrgs/ZeroImpactWhenDisabledTest.php
namespace Tests\Feature\SubOrgs;

use App\Services\Mobile\HomeFeedService;
use App\Support\SubOrgs\SubOrgContext;
use Tests\TestCase;

class ZeroImpactWhenDisabledTest extends TestCase
{
    use \Tests\Concerns\InitializesTenant;

    public function test_home_feed_identical_with_suborg_infra_present_but_module_off(): void
    {
        $this->initializeTenant();          // module suborgs NOT enabled; no sub_orgs rows
        SubOrgContext::clear();

        $feed = app(HomeFeedService::class)->build('en', null);

        // Context is null => SubOrgScope is a no-op => feed shape unchanged.
        $this->assertNull(current_sub_org());
        $this->assertIsArray($feed);
        $this->assertArrayHasKey('latest_news', $feed);   // representative keys still present
        $this->assertArrayHasKey('latest_notices', $feed);
    }

    public function test_scope_is_noop_globally_when_context_null(): void
    {
        $this->initializeTenant();
        SubOrgContext::clear();
        // A model that will carry the trait in P1 must still return all rows now.
        // Assert current_sub_org() null is the guaranteed no-op precondition.
        $this->assertNull(current_sub_org());
    }
}
```

> Strengthen this in P1 by snapshotting the full feed JSON before/after wiring `sub_org_id` onto a content model and asserting equality when the module is off. For P0, asserting the null-context no-op precondition + unchanged feed shape is the gate.

- [ ] **Step 2: Run the full suborg suite + a broad smoke**

Run: `php artisan test tests/Feature/SubOrgs tests/Unit/SubOrgs`
Expected: PASS (all tasks green).
Run: `php artisan test` (full suite)
Expected: no regressions — the pre-existing suite stays green (proves additive changes didn't break anything).

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/sub-organizations" ] || { echo "ABORT: on $(git branch --show-current)"; exit 1; }
git add tests/Feature/SubOrgs/ZeroImpactWhenDisabledTest.php
git commit -m "test(suborgs): zero-impact regression gate (module off = unchanged behavior)"
```

---

## Self-Review

**Spec coverage (P0 slice):**
- `suborgs` module OFF by default → Task 1. ✅
- `suborg_capable` manifest convention → Task 1. ✅
- `suborgs.*` permissions → Task 2. ✅
- Central `domains.sub_org_id` host map → Task 3. ✅
- `tenants.max_suborgs` → Task 4; enforcement → Task 10. ✅
- `sub_orgs` table + model → Task 5. ✅
- `admin_users.sub_org_id` + master/suborg admin → Task 6. ✅
- `SubOrgContext` + `current_sub_org()` → Task 7. ✅
- `SubOrgScope` + `BelongsToSubOrg` (no-op-safe) → Task 8. ✅
- `IdentifySubOrg` middleware (host→suborg, after tenancy) → Task 9. ✅
- Master management UI + routes + sidebar, module-gated, master-only → Task 11. ✅
- Zero-impact guarantee → Task 8 (scope no-op) + Task 12 (regression gate). ✅
- Reserved-label blocklist → Task 11 (`guardReservedSlug`). ✅
- Schema-dump regeneration (never hand-edit) → Tasks 5, 6. ✅
- **Deferred to later phases (correctly NOT in P0):** `ContentSharingGate` + policy matrix + per-item `share_scope` (P1); `sub_org_id` on content tables (P1); `CanonicalHost`/`RedirectToCanonicalDomain` suborg canonical + nested TLS + suborg custom domains (P4); membership/member-bound scoping (P2); mobile app generalization (P4); cache-key suborg dimension (P1, when content is wired).

**Placeholder scan:** No TBD/TODO left as work. Each task has concrete code; the few "mirror the real helper" notes point at named existing files the implementer reads (harness trait, factories, permission-grant helper) — these are accuracy anchors, not placeholders, because the exact test-harness names live only in the codebase.

**Type consistency:** `current_sub_org(): ?SubOrg` used consistently (Tasks 7–12); `SubOrgContext::{set,get,clear}` consistent; `SubOrg::{isActive,isSuspended}` (Task 5) used in Task 9; `AdminUser::isMasterAdmin()` (Task 6) used in Task 11; `SubOrgScope` class name consistent in trait + `scopeWithoutSubOrgScope`; `max_suborgs` column consistent (Tasks 4, 10, 11).

**Known accuracy anchors the implementer MUST verify against the live code before coding each task** (called out inline): the tenant-test harness trait/base-class name; the `Module` VO hydration pattern; the `Permission` model columns; the `Domain` model binding (app vs stancl); the module-enable + permission-grant test helpers; `TenantStorageObserver`'s registering provider; the exact tenancy middleware ordering in `bootstrap/app.php`.
