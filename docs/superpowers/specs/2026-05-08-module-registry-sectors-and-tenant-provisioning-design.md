# Module Registry, Sectors, and Live Tenant Provisioning

**Status:** Approved design — ready for implementation plan.
**Author:** brainstorming session 2026-05-08.
**Scope:** v1.0 of the multi-tenant module/sector taxonomy and the async, live-progress tenant creation flow.

---

## 1. Background

### 1.1 Problem statement

`fewaoms-saas` is a multi-tenant Laravel 12 + stancl/tenancy v3 SaaS. Five interlocking gaps motivated this design:

1. **No discoverable module registry.** Modules are ad-hoc strings scattered across config, route middleware, hardcoded arrays, and a private Livewire `$registry`. There is no single place that says "these are the modules that exist."
2. **No sector / industry taxonomy bound to tenants.** An `Industry` class exists (`generic, tourism, ngo, cooperative, trade`) but reads only `APP_INDUSTRY` env var; there is no per-tenant sector column or persistent mapping between modules and sectors.
3. **No superadmin authoring of sectors and module-sector links.** Both must be runtime-mutable to onboard new verticals (NAMF / automotive next).
4. **Tenant creation form asks for explicit module checklist instead of a sector**, which doesn't scale to ~25 modules and is the wrong question for the operator.
5. **Tenant creation appears frozen.** stancl's `CreateDatabase + MigrateDatabase` runs synchronously inside the Livewire request (5–20s); the only feedback is a Livewire spinner.

### 1.2 Codebase findings (recon — 2026-05-08)

Three half-finished module abstractions exist and don't talk to each other:

| System | Location | Vocabulary | Used at runtime by |
|---|---|---|---|
| **A** — `tenants.enabled_modules` (central JSON column) | Set in superadmin tenant form; mirrored in `plans.included_modules` | **9 coarse keys**: `membership, documents, certificates, finance, messaging, content, pricing, media, ai` | **Nothing.** Set-and-forget; never enforced by middleware. |
| **B** — `AppSetting modules.*` rows (tenant DB) | Toggled via `AppStorePage` Livewire component | **19 fine-grained keys**: `cms_pages, app_slider, media_gallery, press_releases, board_members, founding_members, bulk_sms, certificates, gps_tracking, admin_todos, admin_notes, chats, events, admin_mailbox, fund_raiser, payments, projects, id_cards, downloads` | `CheckModuleEnabled` middleware (this is the *real* gate) |
| **C** — `AppStoreDetailPage.$registry` (private static array) | Per-module metadata: `icon, color, category, version` | Same 19 keys as B (subset of 16 surfaced) | Not importable; only the App Store detail page reads it |

Plus four PR#8 modules (`emergency_contacts, legal_documents, community_alerts, business_directory`) are referenced as `module:` route middleware but live in **none** of the three lists, so they silently default-enable for every tenant.

The `Industry` class is otherwise dead code — well-built, ready to repurpose as the seed for sectors. The public-signup flow already polls a status endpoint for async progress (`/marketing/signup/status/{id}`); superadmin doesn't reuse it.

### 1.3 Decisions locked during brainstorming

| # | Question | Decision |
|---:|---|---|
| 1 | Reconcile the three module systems? | **Unify into ONE module list** with a manifest-as-source-of-truth |
| 2 | Where do modules live? | **Pure config manifest** (`config/modules.php`); DB stores sectors + pivots + per-tenant state only |
| 3 | Module ↔ sector cardinality | **M:N** with editable pivot; manifest declares default sector set |
| 4 | Default install state for new tenants | **Per-module `default_install` in manifest, with optional sector-level pivot override** |
| 5 | Progress UX granularity & transport | **Timeline log table + Livewire `wire:poll.2s`** |
| 6 | Plan / sector composition | **Sector defines visibility, plan defines entitlement;** plan-locked modules render with 🔒 + upgrade CTA, never hidden |

---

## 2. Architecture overview

```
                        ┌──────────────────────────────────────┐
                        │  config/modules.php (CODE, manifest) │
                        │  Source of truth for module EXISTENCE │
                        │   • key, name, icon, requires        │
                        │   • default_sectors[], default_install│
                        └────────────┬─────────────────────────┘
                                     │ read at runtime (cached)
                ┌────────────────────┼────────────────────────────────┐
                ▼                    ▼                                ▼
       ┌────────────────┐   ┌──────────────────┐         ┌────────────────────┐
       │ Tenant App     │   │  Sectors UI      │         │  Module gate       │
       │ Store (Live-   │   │  (superadmin)    │         │  CheckModuleEnabled│
       │  wire)         │   │                  │         │  middleware        │
       └───────┬────────┘   └─────────┬────────┘         └─────────┬──────────┘
               │                      │                            │
               ▼                      ▼                            ▼
   ┌──────────────────────────────────────────────────────────────────────┐
   │                          CENTRAL DB                                  │
   │                                                                      │
   │  sectors                module_sector             tenant_module      │
   │  ┌────────┐             ┌─────────────┐           ┌──────────────┐  │
   │  │ id     │ ◄─────────► │ sector_id   │           │ tenant_id    │  │
   │  │ key    │             │ module_key  │           │ module_key   │  │
   │  │ name   │             │ override_   │           │ is_installed │  │
   │  │ icon   │             │  default_   │           │ installed_at │  │
   │  │ ...    │             │  install    │           │ installed_by │  │
   │  └────────┘             └─────────────┘           └──────────────┘  │
   │                                                                      │
   │  tenants                tenant_provisioning_logs   plans             │
   │  ┌────────────┐         ┌──────────────────────┐  ┌──────────────┐  │
   │  │ + sector_id│         │ tenant_id, step,     │  │ included_    │  │
   │  │   (FK)     │         │  status, started/    │  │  modules[]   │  │
   │  │ - enabled_ │         │  finished, dur, msg  │  │  (new vocab) │  │
   │  │   modules  │         └──────────────────────┘  └──────────────┘  │
   │  │   (DROP)   │                                                     │
   │  └────────────┘                                                     │
   └──────────────────────────────────────────────────────────────────────┘
                                     │
                                     │ ModuleStateService.setInstalled() mirrors:
                                     ▼
                          ┌────────────────────────────┐
                          │   TENANT DB (per tenant)   │
                          │   app_settings             │
                          │     modules.<key> = bool   │
                          │   (read by middleware)     │
                          └────────────────────────────┘
```

**Three roles, three owners:**

- **Code** owns *what modules exist* (manifest).
- **DB** owns *which sectors include which modules*, and *which tenants have installed which modules* (sectors, module_sector pivot, tenant_module pivot).
- **`ModuleStateService` (single funnel)** owns *transitions* — every install/uninstall/lock-recompute goes through it; it handles dependency checks, central writes, mirror to tenant AppSetting, and audit.

---

## 3. Data model

### 3.1 New tables (central DB)

```php
// 2026_05_08_100000_create_sectors_table.php
Schema::create('sectors', function (Blueprint $t) {
    $t->id();
    $t->string('key', 64)->unique();          // 'cooperative', 'tourism', 'automotive'
    $t->string('name');                       // 'Cooperative'
    $t->string('icon', 64)->nullable();       // heroicon key
    $t->string('color', 32)->nullable();      // tailwind palette name
    $t->text('description')->nullable();
    $t->unsignedInteger('sort_order')->default(0);
    $t->boolean('is_active')->default(true);
    $t->timestamps();
});

// 2026_05_08_100100_create_module_sector_table.php
Schema::create('module_sector', function (Blueprint $t) {
    $t->id();
    $t->foreignId('sector_id')->constrained()->cascadeOnDelete();
    $t->string('module_key', 64);              // references config/modules.php (no FK because it's a config key)
    $t->boolean('override_default_install')->nullable();  // null = use manifest default; true/false overrides
    $t->unsignedInteger('sort_order')->default(0);
    $t->timestamps();
    $t->unique(['sector_id', 'module_key']);
    $t->index('module_key');
});

// 2026_05_08_100200_create_tenant_module_table.php
Schema::create('tenant_module', function (Blueprint $t) {
    $t->id();
    $t->string('tenant_id', 64);
    $t->string('module_key', 64);
    $t->boolean('is_installed')->default(false);
    $t->boolean('is_locked_by_plan')->default(false);    // computed at provision time + on plan change
    $t->timestamp('installed_at')->nullable();
    $t->timestamp('uninstalled_at')->nullable();
    $t->foreignId('installed_by_admin_user_id')->nullable();
    $t->json('install_metadata')->nullable();            // version_at_install, source, etc.
    $t->timestamps();
    $t->unique(['tenant_id', 'module_key']);
    $t->index('module_key');                              // "all tenants with X" queries
    $t->index(['tenant_id', 'is_installed']);             // App Store rendering
    $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
});

// 2026_05_08_100300_create_tenant_provisioning_logs_table.php
Schema::create('tenant_provisioning_logs', function (Blueprint $t) {
    $t->id();
    $t->string('tenant_id', 64);
    $t->string('step', 64);                               // 'validate', 'create_db', 'migrate', 'seed_modules', 'create_admin', 'attach_subscription', 'send_welcome'
    $t->string('status', 16);                             // 'started', 'done', 'failed', 'skipped'
    $t->text('message')->nullable();                      // user-friendly text or error
    $t->json('metadata')->nullable();                     // {migrations_done: 23, total: 70}, etc.
    $t->timestamp('started_at')->useCurrent();
    $t->timestamp('finished_at')->nullable();
    $t->unsignedInteger('duration_ms')->nullable();
    $t->timestamps();
    $t->index(['tenant_id', 'started_at']);
    $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
});
```

### 3.2 Tenants table changes

```php
// 2026_05_08_100400_add_sector_id_to_tenants.php
Schema::table('tenants', function (Blueprint $t) {
    $t->foreignId('sector_id')->nullable()->after('admin_name')->constrained('sectors')->nullOnDelete();
});

// data migration runs here (see §8): backfill existing tenants → sector 'generic'

// 2026_05_08_100500_drop_enabled_modules_from_tenants.php
Schema::table('tenants', function (Blueprint $t) {
    $t->dropColumn('enabled_modules');                    // never enforced; safe to drop
});
```

`enabled_modules` is dropped because the recon confirmed `CheckModuleEnabled` middleware never reads it. It was set-and-forgot.

---

## 4. Module manifest format

```php
// config/modules.php
return [
    'cms_pages' => [
        'name'              => 'CMS Pages',
        'description'       => 'Static pages — about, contact, terms.',
        'icon'              => 'document-text',
        'color'             => 'blue',
        'category'          => 'Content',                  // existing AppStoreDetailPage categories preserved
        'version'           => '1.0',
        'default_sectors'   => ['*'],                      // '*' = seed into ALL sectors
        'default_install'   => true,                       // turn ON by default
        'requires'          => [],                         // module dependencies
        'plan_capability'   => 'content',                  // maps to old 9-key plan vocabulary for translation step
    ],
    'legal_documents' => [
        'name'              => 'Legal Documents',
        'icon'              => 'scale',
        'color'             => 'gray',
        'category'          => 'Documents',
        'version'           => '1.0',
        'default_sectors'   => ['cooperative', 'ngo', 'trade'],
        'default_install'   => false,
        'requires'          => [],
        'plan_capability'   => 'documents',
    ],
    'gps_tracking' => [
        'name'              => 'GPS Tracking',
        'icon'              => 'map-pin',
        'color'             => 'red',
        'category'          => 'Tracking',
        'version'           => '1.0',
        'default_sectors'   => ['tourism', 'trade'],
        'default_install'   => false,
        'requires'          => [],
        'plan_capability'   => 'ai',                       // example: paid plan only
    ],
    'fund_raiser' => [
        'name'              => 'Fund Raiser',
        'icon'              => 'heart',
        'category'          => 'Finance',
        'default_sectors'   => ['cooperative', 'ngo'],
        'default_install'   => false,
        'requires'          => ['payments'],               // can't have fund_raiser without payments
        'plan_capability'   => 'finance',
    ],
    // ... ~25 modules total (union of existing 9 + 19 + PR#8 keys, deduped)
];
```

Single `ModuleRegistry` service reads this:

```php
// app/Support/Modules/ModuleRegistry.php
class ModuleRegistry
{
    public static function all(): Collection;             // all modules as Module value objects
    public static function get(string $key): ?Module;
    public static function exists(string $key): bool;
    public static function forSector(string $sectorKey): Collection;   // sector ∩ manifest
    public static function dependents(string $key): Collection;        // modules that require this one
}
```

`Module` is a value object (not Eloquent), so it's importable from anywhere without DB calls.

---

## 5. Service layer

```php
// app/Services/Modules/ModuleStateService.php
class ModuleStateService
{
    public function setInstalled(Tenant $t, string $key, bool $installed, ?AdminUser $by = null): void
    {
        // 1. Validate: module exists in manifest
        // 2. Validate: dependency check (can't install if missing requires; can't uninstall if dependents installed)
        // 3. Validate: plan allows it (or is_locked_by_plan is on; superadmin bypass)
        // 4. Write tenant_module row in central DB (upsert)
        // 5. Dispatch ModuleStateChanged event
        // 6. Listener mirrors to tenant AppSetting + flushes settings cache
        // 7. Audit log
    }

    public function bulkInstallForTenant(Tenant $t, array $keys): array;  // returns conflicts
    public function provisionDefaultsForNewTenant(Tenant $t): void;       // called by ProvisionTenantJob
    public function recomputeLockState(Tenant $t): void;                  // called when plan changes
}
```

This is the **single funnel**. Tenant App Store toggle, superadmin bulk-toggle, and provisioning job all call this method. No direct writes to `tenant_module` from anywhere else.

```php
// app/Listeners/MirrorModuleStateToTenant.php
class MirrorModuleStateToTenant
{
    public function handle(ModuleStateChanged $e): void
    {
        $e->tenant->run(function () use ($e) {
            AppSetting::updateOrCreate(
                ['key' => "modules.{$e->moduleKey}"],
                ['value_bool' => $e->isInstalled]
            );
            Settings::flushCache();
        });
    }
}
```

If the mirror fails, the central row is canonical. v1 logs the mirror failure; v1.1 adds a retry job.

---

## 6. Tenant creation flow

### 6.1 Form (superadmin)

```
┌─ Create tenant ───────────────────────────────┐
│ Name           [ Acme Cooperative          ]  │
│ Slug           [ acme-cooperative           ] │
│ Sector         [ Cooperative           ▼ ]   │← sectors from DB
│ Plan           [ Free Trial            ▼ ]   │
│ Admin name     [ Ram Sharma                ] │
│ Admin email    [ admin@acme.example         ] │
│                                                │
│ ▶ Show modules included in this sector + plan │← collapsed preview
│   ✓ members         (default ON)               │
│   ✓ content         (default ON)               │
│   ✓ chats           (default ON)               │
│   ☐ legal_documents (visible, opt-in)          │
│   ☐ fund_raiser     (visible, opt-in)          │
│   🔒 gps_tracking   (locked — upgrade plan)    │
│                                                │
│ [ Create tenant ]                              │
└────────────────────────────────────────────────┘
```

Submit handler is **fully async**:

```php
// app/Livewire/Superadmin/Tenants/TenantForm.php
public function save(): void
{
    $this->validate();
    $tenant = Tenant::create([
        'id'         => $this->slug,
        'name'       => $this->name,
        'slug'       => $this->slug,
        'sector_id'  => $this->sector_id,
        'admin_name' => $this->admin_name,
        'admin_email'=> $this->admin_email,
        'status'     => 'provisioning',     // existing enum value (added 2026-04-29)
    ]);
    $tenant->domains()->create(['domain' => $this->slug, 'is_primary' => true]);

    // Dispatch full provisioning to queue. Nothing happens synchronously now.
    ProvisionTenantJob::dispatch($tenant->id, $this->plan_id, auth('superadmin')->id());

    $this->redirect(
        route('superadmin.tenants.provisioning', $tenant),
        navigate: true
    );
}
```

The blocking `CreateDatabase + MigrateDatabase` is moved INTO the job (we change stancl `shouldBeQueued()` from `false` to `true` — see §11).

### 6.2 Provisioning job (rewritten)

```php
// app/Jobs/ProvisionTenantJob.php
public function handle(): void
{
    $tenant = Tenant::findOrFail($this->tenantId);

    $this->log('validate',           fn() => $this->validate());
    $this->log('create_db',          fn() => $tenant->createDatabase());
    $this->log('migrate',            fn() => $this->runMigrations($tenant));     // counts files, updates metadata mid-run
    $this->log('seed_sector_modules',fn() => app(ModuleStateService::class)->provisionDefaultsForNewTenant($tenant));
    $this->log('seed_app_data',      fn() => $this->runTenantSeeders($tenant));   // RolesAndPermissions, StaticPages, etc.
    $this->log('create_admin',       fn() => $this->createAdminUser($tenant));
    $this->log('attach_subscription',fn() => $this->attachTrial($tenant));
    $this->log('send_welcome',       fn() => $this->sendWelcomeEmail($tenant));

    $tenant->update(['status' => 'active']);
}

private function log(string $step, callable $work): void
{
    $row = ProvisioningLog::create(['tenant_id' => $this->tenantId, 'step' => $step, 'status' => 'started']);
    $started = microtime(true);
    try {
        $result = $work();
        $row->update([
            'status' => 'done',
            'finished_at' => now(),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'metadata' => is_array($result) ? $result : null,
        ]);
    } catch (\Throwable $e) {
        $row->update([
            'status' => 'failed',
            'finished_at' => now(),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'message' => $e->getMessage(),
        ]);
        throw $e;        // marks job as failed; failed() handler updates tenant.status
    }
}
```

### 6.3 Progress UI

```
┌─ Provisioning  acme-cooperative ─────────────────────┐
│ Sector: Cooperative   ·  Plan: Free Trial             │
│                                                        │
│ ✅ Validate input                          0.05 s      │
│ ✅ Create central tenant row               0.12 s      │
│ ✅ Create tenant database                  1.21 s      │
│ ✅ Run migrations  70 / 70                 4.51 s      │← live counter via metadata json
│ ✅ Seed sector modules                     0.83 s      │
│    │ 3 installed, 4 visible, 3 locked-by-plan          │
│ ⏳ Seed app data    RolesAndPermissions     5.20 s     │
│                                                        │
│ Elapsed 12.0 s                          [ View logs ▾] │
└────────────────────────────────────────────────────────┘
                                 wire:poll.2s   ← every 2s
```

Livewire `TenantProvisioningPage` reads `ProvisioningLog::where('tenant_id', $id)->orderBy('started_at')`. When all steps `done` AND `tenant.status='active'`, it auto-redirects to the tenant detail page.

On any step `failed`, the row turns red, polling stops, the error message is shown, and a "Retry" link appears. Retry is **v1.1**; for v1, "View error" + manual cleanup (rollback DB, retry job dispatch) is acceptable.

---

## 7. App Store (tenant side)

```
┌─ App Store ─ tenant: acme-cooperative ─────────────────┐
│ Sector: Cooperative              [filter: All ▾  ⌕]    │
│                                                         │
│ ✓ Members              v1.0    [INSTALLED] [ Configure ]│
│ ✓ Content              v1.0    [INSTALLED] [ Configure ]│
│ ✓ Chats                v1.0    [INSTALLED] [ Configure ]│
│   Legal Documents      v1.0    [ Install ]              │
│   Fund Raiser          v1.0    [ Install ]              │← requires payments (auto-prompt)
│ 🔒 GPS Tracking        v1.0    Upgrade plan to use     │
│                                                         │
│   Press Releases       v1.0    [ Install ]              │
│   ...                                                   │
└─────────────────────────────────────────────────────────┘
```

- **Install** → `ModuleStateService::setInstalled(tenant, key, true)`. If `requires` are unmet, a modal asks: "Installing X needs Y. Install both?"
- **Uninstall** → if any installed module has this in its `requires`, refuse + show dependents list.
- **Locked tile** → static "upgrade" CTA, no toggle.
- Filters: All / Installed / Available / Locked.

---

## 8. Migration & backfill

Order of migration files matters; transactions wrap data steps where possible:

| # | Migration | Effect |
|---:|---|---|
| 1 | `create_sectors_table` | empty `sectors` table |
| 2 | `seed_sectors` (data migration class) | inserts 5 rows: `generic, cooperative, ngo, tourism, trade` — taken from `Industry::available()` |
| 3 | `create_module_sector_table` | empty pivot |
| 4 | `seed_module_sector_from_manifest` | walks manifest; for each module with `default_sectors`, inserts pivot rows. `'*'` expands to all current sectors |
| 5 | `create_tenant_module_table` | empty |
| 6 | `create_tenant_provisioning_logs_table` | empty |
| 7 | `add_sector_id_to_tenants` | nullable FK; backfill all existing tenants → `sector_id = sectors.where('key','generic')->id` |
| 8 | `backfill_tenant_module_from_appsettings` (data migration class) | for each existing tenant, read tenant DB `app_settings` rows like `modules.<key>` and INSERT into `tenant_module` so live tenants don't lose their state |
| 9 | `migrate_plan_included_modules_vocabulary` | snapshots `plans.included_modules` to `plan_migration_backup` table, then translates each plan's `included_modules` from old 9-key to new fine-grained vocabulary using `manifest[key].plan_capability` reverse map |
| 10 | `drop_enabled_modules_from_tenants` | column removed |

After step 10, every existing tenant + plan + tenant DB AppSetting is preserved in the new model.

For the `test` tenant we seeded earlier this session: it gets `sector_id = generic`; all currently-installed AppSetting modules mirrored to `tenant_module`. No interruption.

---

## 9. Files to create / modify

**New (creation order):**

- `config/modules.php`
- `app/Support/Modules/Module.php` (value object)
- `app/Support/Modules/ModuleRegistry.php`
- `app/Models/Sector.php`
- `app/Models/ModuleSector.php`
- `app/Models/TenantModule.php`
- `app/Models/ProvisioningLog.php`
- `app/Services/Modules/ModuleStateService.php`
- `app/Events/ModuleStateChanged.php`
- `app/Listeners/MirrorModuleStateToTenant.php`
- `app/Livewire/Superadmin/Sectors/SectorList.php`
- `app/Livewire/Superadmin/Sectors/SectorEdit.php`
- `app/Livewire/Superadmin/Modules/ModuleList.php` (read-only)
- `app/Livewire/Superadmin/Tenants/TenantProvisioningPage.php`
- `resources/views/livewire/superadmin/sectors/{sector-list,sector-edit}.blade.php`
- `resources/views/livewire/superadmin/modules/module-list.blade.php`
- `resources/views/livewire/superadmin/tenants/tenant-provisioning-page.blade.php`
- 10 migration files (§3 + §8)
- `database/seeders/SectorSeeder.php`
- `database/seeders/ModuleSectorSeeder.php`
- Tests (§10)

**Modified:**

- `app/Livewire/Superadmin/Tenants/TenantForm.php` — sector picker; remove `enabled_modules` checkboxes; redirect to provisioning page after dispatch
- `resources/views/livewire/superadmin/tenants/tenant-form.blade.php` — sector picker UI; module preview block
- `app/Livewire/Admin/AppStorePage.php` — read from `ModuleRegistry::forSector($tenant->sector)` instead of hardcoded list; route writes through `ModuleStateService`
- `app/Livewire/Admin/AppStoreDetailPage.php` — replace private `$registry` with `ModuleRegistry::get($key)`
- `app/Models/Tenant.php` — `sector()` relation; rewrite `planAllowsModule()` against new vocabulary
- `app/Http/Middleware/CheckModuleEnabled.php` — keep reading AppSetting (fast path); add a defensive central fallback if AppSetting row missing
- `app/Jobs/ProvisionTenantJob.php` — rewritten with stepped helpers + `ProvisioningLog` writes
- `app/Providers/TenancyServiceProvider.php` — `shouldBeQueued(true)` so DB creation is async
- `routes/web.php` — superadmin sector + module + provisioning routes

**Deleted:**

- `tenants.enabled_modules` column (step 10 migration)
- The hardcoded list inside `Settings::enabledModules()` (replaced by registry calls; ripped out in a follow-up PR)

---

## 10. Tests

Each layer gets focused tests. Targets to satisfy `composer test`:

- `tests/Unit/Modules/ModuleRegistryTest.php` — manifest parsing, `forSector()`, `dependents()`, `'*'` expansion
- `tests/Unit/Modules/ModuleTest.php` — value-object semantics
- `tests/Unit/Services/ModuleStateServiceTest.php` — install/uninstall, dependency rules, plan-lock bypass for superadmin, mirror dispatch
- `tests/Feature/Listeners/MirrorModuleStateToTenantTest.php` — listener writes AppSetting in tenant context, flushes cache
- `tests/Feature/Superadmin/SectorCrudTest.php` — sector list / create / edit / soft-delete
- `tests/Feature/Superadmin/ModuleSectorPivotTest.php` — attach/detach module to/from sector, override flag
- `tests/Feature/Superadmin/TenantFormTest.php` — submit dispatches `ProvisionTenantJob` and redirects to provisioning page; no synchronous DB creation
- `tests/Feature/Jobs/ProvisionTenantJobTest.php` — happy path: 8 log rows in correct order, all `done`, tenant.status flips to `active`. Failure path: failing step writes `failed`, tenant.status stays `provisioning`, exception bubbles
- `tests/Feature/Livewire/TenantProvisioningPageTest.php` — renders log rows; `wire:poll` re-renders; auto-redirect on success
- `tests/Feature/Tenant/AppStorePageTest.php` — sector-filtered visibility; locked vs available rendering; install/uninstall round-trip; `requires` modal; uninstall blocked by dependents
- `tests/Feature/Migration/BackfillTenantModuleTest.php` — given a tenant DB with `app_settings.modules.chats=true`, after running step-8 migration, `tenant_module` has the matching central row
- `tests/Feature/Migration/PlanVocabularyMigrationTest.php` — old plan with `included_modules: ['messaging','content']` translates to new vocabulary correctly; backup row exists

---

## 11. Risks & mitigations

| Risk | Mitigation |
|---|---|
| `shouldBeQueued(true)` on stancl → queue worker must be running, otherwise tenant create silently hangs | Provisioning UI polls `ProvisioningLog`; if no row appears within 30s, surface "Queue worker not running?" warning. Document worker startup in `deploy/README.md` |
| Backfill (step 8) fails on a corrupted tenant DB | Wrap each tenant in its own try/catch; log failures to a backfill report; admin can re-run on individual tenants |
| Manifest grows large (50+ modules) → `config:cache` size | Manifest is plain PHP array, fast. No real concern at <500 modules |
| Plan vocabulary translation (step 9) loses data | Snapshot `plans.included_modules` to a `plan_migration_backup` table before translation; superadmin can review |
| Two tenants with same `module_sector` pivot toggle the same module concurrently | Idempotent upsert + last-write-wins is fine for AppSetting; central pivot is per-tenant so no contention |
| Manifest key referenced in `module:` route middleware doesn't exist (typo) | `ModuleRegistry::exists()` check on app boot; throw a clear error in dev; log + 404 in prod |
| Tenant fails mid-provisioning, leaves orphaned tenant DB | `ProvisionTenantJob::failed()` handler sets `tenant.status = 'pending_deletion'` + `deletion_scheduled_at = now()+1h`; `tenants:purge-expired` cleans up. Manual rollback button shipped in v1.1 |

---

## 12. Out of scope for v1.0

- **Retry-from-failed-step** in provisioning UI (v1: "View error" only; manual cleanup)
- **Superadmin bulk module toggle** ("install `chats` for all tenants") — schema supports it; UI later
- **Module versions / upgrade flow** — manifest has `version` field but no migration helper yet
- **Sector-aware seeders beyond module pre-installation** (e.g. cooperative-specific membership types) — a follow-up "sectoral data layer"
- **Tenant-driven sector change post-creation** — for now sector is set at creation and superadmin-only-editable
- **Public signup form sector picker** — same backend, different UI; ship after v1 lands
- **Module dependency conflict UI beyond simple "missing requires"** — circular deps, version conflicts, deprecation notices, etc.
- **Real-time WebSocket transport** — `wire:poll.2s` is fine for one-shot provisioning
- **Per-deployment module metadata override** (NAMF white-label rebrand) — manifest is shared today; option to add a `modules` DB table for overrides exists in design notes (Option B) but deferred

---

## 13. v1.0 build order

Implement, in this order (each step lands as its own commit; tests at each step):

1. Manifest + `ModuleRegistry` + `Module` value object (no DB)
2. Sectors table + seed + `Sector` model
3. `module_sector` pivot + seed from manifest
4. Add `sector_id` to tenants + backfill existing → `generic`
5. `tenant_module` table + `TenantModule` model
6. `ModuleStateService` + `ModuleStateChanged` event + `MirrorModuleStateToTenant` listener
7. `tenant_provisioning_logs` table + `ProvisioningLog` model
8. Rewrite `ProvisionTenantJob` with stepped logging
9. Switch stancl `TenancyServiceProvider` to `shouldBeQueued(true)`
10. Superadmin Sector CRUD UIs (`SectorList`, `SectorEdit`)
11. Superadmin read-only Module list page
12. Tenant form: sector picker + plan picker + async submit + redirect to provisioning page
13. Tenant `Provisioning` page (Livewire `wire:poll.2s`)
14. Tenant App Store rewrite (read from registry, gate by plan, requires-check)
15. Backfill `tenant_module` from existing AppSetting (data migration)
16. Plan vocabulary migration (with backup table)
17. Drop `tenants.enabled_modules`
18. Documentation pass: update `deploy/README.md` (queue worker requirement), `CLAUDE.md` (module taxonomy), and create `docs/30-modules/module-registry.md`

---

## 14. Acceptance criteria

A v1.0 release is acceptable when:

1. **Sector picker** appears in superadmin tenant create form; the obsolete `enabled_modules` checkboxes are gone
2. **Sector CRUD + module-sector pivot management** works in superadmin (`/superadmin/sectors`)
3. **Tenant create** dispatches the job and immediately redirects to `/superadmin/tenants/{id}/provisioning`
4. **Provisioning page** updates live (≤2s lag) showing each step with elapsed time; auto-redirects to tenant detail on success; shows error on failure
5. **Tenant App Store** lists exactly the modules attached to the tenant's sector via the pivot; pre-installs those flagged `default_install=true` (or sector-overridden); locks plan-out modules with upgrade CTA; respects `requires` on install/uninstall
6. **`CheckModuleEnabled` middleware** still gates routes correctly post-migration: existing tenants' state is preserved (verified via backfill test)
7. **All test suites pass** (`composer test` green); zero `tenants.enabled_modules` references in code
8. **Existing live tenants** (the `test` tenant we seeded today) continue to work without manual intervention
9. **PR#8 modules** (`emergency_contacts, legal_documents, community_alerts, business_directory`) appear explicitly in the manifest with sectors + defaults declared
10. **Queue worker requirement** is documented in `deploy/README.md`; the production VPS has the worker running under supervisord (`fewaoms-app` already runs `queue:work` per existing supervisord config — verify it picks up `provisioning` queue)
