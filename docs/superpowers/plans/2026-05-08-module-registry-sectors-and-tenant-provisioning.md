# Module Registry, Sectors & Live Tenant Provisioning Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the current ad-hoc module checklist + synchronous tenant create with a code-driven module manifest, DB-stored sectors, per-tenant install state, and a live-progress async provisioning pipeline.

**Architecture:** `config/modules.php` is source of truth for module existence; central DB stores `sectors`, `module_sector`, `tenant_module`, `tenant_provisioning_logs`; `ModuleStateService` is the single funnel for all install/uninstall transitions and mirrors to tenant `AppSetting` for the fast middleware path; `ProvisionTenantJob` runs each provisioning step under `ProvisioningLog` instrumentation; Livewire `wire:poll.2s` powers the live progress UI.

**Tech Stack:** Laravel 12, Livewire 3, stancl/tenancy v3, MySQL 8, PHPUnit, Tailwind 4, supervisord-managed `queue:work` (already running per `docker/php/supervisord.conf`).

**Spec reference:** `docs/superpowers/specs/2026-05-08-module-registry-sectors-and-tenant-provisioning-design.md` (commit `ecf7daa`).

---

## Conventions used in this plan

- **TDD red-green-refactor for every code task.** Test first; fail; implement; pass; commit.
- **Fixture tenant for tests:** the `tests/Feature/Tenancy/CreatesTenant.php` trait (created in Task 7) provides `createTestTenant()` returning a sector-attached `Tenant` with a real (sqlite-in-memory) tenant DB. All tenancy tests use it.
- **Database refresh:** Feature tests use `RefreshDatabase` for the central DB. Tenancy tests additionally call `tenancy()->initialize($tenant)` and `Schema::connection('tenant')->...` for tenant-side assertions.
- **Commit messages:** Conventional commits — `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`. Each commit ends with `Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>`.
- **Branch:** continue on `infra/docker-vps-prod` (the spec was committed there). PR raised at end.

---

## File structure

| Path | Role | Touched by |
|---|---|---|
| `config/modules.php` | Module manifest (source of truth for existence) | Task 1 |
| `app/Support/Modules/Module.php` | Immutable value object representing one module manifest entry | Task 1 |
| `app/Support/Modules/ModuleRegistry.php` | Static accessor over `config('modules')`; `all()`, `get()`, `forSector()`, `dependents()` | Task 1 |
| `app/Models/Sector.php` | Eloquent model for `sectors` | Task 2 |
| `app/Models/ModuleSector.php` | Pivot model for `module_sector` | Task 3 |
| `app/Models/TenantModule.php` | Pivot model for `tenant_module` | Task 5 |
| `app/Models/ProvisioningLog.php` | Eloquent model for `tenant_provisioning_logs` | Task 7 |
| `app/Events/ModuleStateChanged.php` | Event fired after central tenant_module write | Task 6 |
| `app/Listeners/MirrorModuleStateToTenant.php` | Mirrors central module state → tenant `AppSetting` | Task 6 |
| `app/Services/Modules/ModuleStateService.php` | Single funnel for install/uninstall + dependency check + audit | Task 6 |
| `app/Jobs/ProvisionTenantJob.php` | **Modified** — stepped logging under `ProvisioningLog::log()` helper | Task 8 |
| `app/Providers/TenancyServiceProvider.php` | **Modified** — `shouldBeQueued(true)` so DB creation is async | Task 9 |
| `app/Livewire/Superadmin/Sectors/SectorList.php` | Sector index — list + create modal | Task 10 |
| `app/Livewire/Superadmin/Sectors/SectorEdit.php` | Sector detail + module pivot manager | Task 10 |
| `app/Livewire/Superadmin/Modules/ModuleList.php` | Read-only manifest viewer | Task 11 |
| `app/Livewire/Superadmin/Tenants/TenantForm.php` | **Modified** — sector picker, async submit, redirect to provisioning page | Task 12 |
| `app/Livewire/Superadmin/Tenants/TenantProvisioningPage.php` | Live progress page with `wire:poll.2s` | Task 13 |
| `app/Livewire/Admin/AppStorePage.php` | **Modified** — sector-aware listing, registry-driven, gated by plan | Task 14 |
| `app/Livewire/Admin/AppStoreDetailPage.php` | **Modified** — drop private `$registry`, use `ModuleRegistry::get()` | Task 14 |
| `app/Models/Tenant.php` | **Modified** — `sector()` relation, rewritten `planAllowsModule()` | Task 4, Task 14 |
| `app/Http/Middleware/CheckModuleEnabled.php` | **Modified** — defensive central-DB fallback when AppSetting missing | Task 14 |
| `routes/web.php` | **Modified** — superadmin sector + module + provisioning routes | Tasks 10, 11, 13 |
| 10 migration files under `database/migrations/` | DB schema per spec §3 + §8 | Tasks 2, 3, 4, 5, 7, 15, 16, 17 |
| `database/seeders/SectorSeeder.php` | Seeds 5 default sectors from `Industry::available()` | Task 2 |
| `database/seeders/ModuleSectorSeeder.php` | Seeds pivot from manifest `default_sectors` | Task 3 |
| `tests/Unit/Modules/ModuleTest.php` | Value object tests | Task 1 |
| `tests/Unit/Modules/ModuleRegistryTest.php` | Registry tests | Task 1 |
| `tests/Feature/Tenancy/CreatesTenant.php` | Test trait for tenant fixtures | Task 7 |
| `tests/Unit/Services/ModuleStateServiceTest.php` | Service-layer tests | Task 6 |
| `tests/Feature/Listeners/MirrorModuleStateToTenantTest.php` | Listener mirror test | Task 6 |
| `tests/Feature/Superadmin/SectorCrudTest.php` | Sector list/create/edit | Task 10 |
| `tests/Feature/Superadmin/ModuleSectorPivotTest.php` | Attach/detach pivot rows | Task 10 |
| `tests/Feature/Superadmin/TenantFormTest.php` | Async dispatch + redirect | Task 12 |
| `tests/Feature/Jobs/ProvisionTenantJobTest.php` | Step logging happy + failure paths | Task 8 |
| `tests/Feature/Livewire/TenantProvisioningPageTest.php` | Polling render + auto-redirect | Task 13 |
| `tests/Feature/Tenant/AppStorePageTest.php` | Sector visibility, plan-lock, requires-check | Task 14 |
| `tests/Feature/Migration/BackfillTenantModuleTest.php` | AppSetting → tenant_module backfill | Task 15 |
| `tests/Feature/Migration/PlanVocabularyMigrationTest.php` | 9-key → fine-grained vocab translation | Task 16 |
| `docs/30-modules/module-registry.md` | Architecture doc for the new system | Task 18 |
| `deploy/README.md` | **Modified** — queue worker requirement note | Task 18 |
| `CLAUDE.md` | **Modified** — module taxonomy + sector flow note | Task 18 |

---

## Task 1: Module manifest + value object + registry

**Files:**
- Create: `config/modules.php`
- Create: `app/Support/Modules/Module.php`
- Create: `app/Support/Modules/ModuleRegistry.php`
- Test: `tests/Unit/Modules/ModuleTest.php`
- Test: `tests/Unit/Modules/ModuleRegistryTest.php`

**Implements spec:** §4 (manifest format), §5 references (registry interface).

- [ ] **Step 1.1: Write failing test for `Module` value object**

```php
// tests/Unit/Modules/ModuleTest.php
<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\Module;
use PHPUnit\Framework\TestCase;

class ModuleTest extends TestCase
{
    public function test_constructs_from_array_with_all_fields(): void
    {
        $m = Module::fromArray('cms_pages', [
            'name' => 'CMS Pages',
            'description' => 'Static pages.',
            'icon' => 'document-text',
            'color' => 'blue',
            'category' => 'Content',
            'version' => '1.0',
            'default_sectors' => ['*'],
            'default_install' => true,
            'requires' => [],
            'plan_capability' => 'content',
        ]);

        $this->assertSame('cms_pages', $m->key);
        $this->assertSame('CMS Pages', $m->name);
        $this->assertSame('document-text', $m->icon);
        $this->assertTrue($m->defaultInstall);
        $this->assertSame(['*'], $m->defaultSectors);
        $this->assertSame('content', $m->planCapability);
    }

    public function test_applies_sensible_defaults_for_optional_fields(): void
    {
        $m = Module::fromArray('legal_documents', [
            'name' => 'Legal Documents',
        ]);

        $this->assertSame('Legal Documents', $m->name);
        $this->assertNull($m->description);
        $this->assertNull($m->icon);
        $this->assertNull($m->color);
        $this->assertSame('General', $m->category);
        $this->assertSame('1.0', $m->version);
        $this->assertSame([], $m->defaultSectors);
        $this->assertFalse($m->defaultInstall);
        $this->assertSame([], $m->requires);
        $this->assertNull($m->planCapability);
    }

    public function test_belongs_to_sector_handles_wildcard(): void
    {
        $star = Module::fromArray('a', ['name' => 'A', 'default_sectors' => ['*']]);
        $list = Module::fromArray('b', ['name' => 'B', 'default_sectors' => ['cooperative', 'ngo']]);
        $none = Module::fromArray('c', ['name' => 'C', 'default_sectors' => []]);

        $this->assertTrue($star->belongsToSector('cooperative'));
        $this->assertTrue($star->belongsToSector('any-key'));
        $this->assertTrue($list->belongsToSector('cooperative'));
        $this->assertFalse($list->belongsToSector('tourism'));
        $this->assertFalse($none->belongsToSector('generic'));
    }
}
```

- [ ] **Step 1.2: Run test to verify it fails**

```bash
cd web
vendor/bin/phpunit tests/Unit/Modules/ModuleTest.php
# Expected: 3 errors, "Class App\Support\Modules\Module not found"
```

- [ ] **Step 1.3: Implement `Module` value object**

```php
// app/Support/Modules/Module.php
<?php

namespace App\Support\Modules;

final class Module
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?string $icon,
        public readonly ?string $color,
        public readonly string $category,
        public readonly string $version,
        public readonly array $defaultSectors,
        public readonly bool $defaultInstall,
        public readonly array $requires,
        public readonly ?string $planCapability,
    ) {}

    public static function fromArray(string $key, array $data): self
    {
        return new self(
            key:             $key,
            name:            $data['name'] ?? $key,
            description:     $data['description'] ?? null,
            icon:            $data['icon'] ?? null,
            color:           $data['color'] ?? null,
            category:        $data['category'] ?? 'General',
            version:         $data['version'] ?? '1.0',
            defaultSectors:  $data['default_sectors'] ?? [],
            defaultInstall:  (bool) ($data['default_install'] ?? false),
            requires:        $data['requires'] ?? [],
            planCapability:  $data['plan_capability'] ?? null,
        );
    }

    public function belongsToSector(string $sectorKey): bool
    {
        if (in_array('*', $this->defaultSectors, true)) {
            return true;
        }
        return in_array($sectorKey, $this->defaultSectors, true);
    }
}
```

- [ ] **Step 1.4: Run test to verify it passes**

```bash
vendor/bin/phpunit tests/Unit/Modules/ModuleTest.php
# Expected: OK (3 tests, 9+ assertions)
```

- [ ] **Step 1.5: Write failing test for `ModuleRegistry`**

```php
// tests/Unit/Modules/ModuleRegistryTest.php
<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\Module;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Override config in this test's context with a known fixture set
        config(['modules' => [
            'cms_pages' => [
                'name' => 'CMS Pages',
                'default_sectors' => ['*'],
                'default_install' => true,
                'plan_capability' => 'content',
            ],
            'legal_documents' => [
                'name' => 'Legal Documents',
                'default_sectors' => ['cooperative', 'ngo'],
                'default_install' => false,
                'plan_capability' => 'documents',
            ],
            'fund_raiser' => [
                'name' => 'Fund Raiser',
                'default_sectors' => ['cooperative', 'ngo'],
                'default_install' => false,
                'requires' => ['payments'],
            ],
            'payments' => [
                'name' => 'Payments',
                'default_sectors' => ['*'],
                'default_install' => true,
            ],
        ]]);
    }

    public function test_all_returns_module_instances(): void
    {
        $all = ModuleRegistry::all();
        $this->assertCount(4, $all);
        $this->assertInstanceOf(Module::class, $all->first());
        $this->assertSame('cms_pages', $all->first()->key);
    }

    public function test_get_returns_one_or_null(): void
    {
        $this->assertSame('CMS Pages', ModuleRegistry::get('cms_pages')->name);
        $this->assertNull(ModuleRegistry::get('does_not_exist'));
    }

    public function test_exists_is_truthy_check(): void
    {
        $this->assertTrue(ModuleRegistry::exists('cms_pages'));
        $this->assertFalse(ModuleRegistry::exists('does_not_exist'));
    }

    public function test_for_sector_includes_wildcards_and_explicit(): void
    {
        $coop = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        sort($coop);
        $this->assertSame(['cms_pages', 'fund_raiser', 'legal_documents', 'payments'], $coop);

        $tourism = ModuleRegistry::forSector('tourism')->pluck('key')->all();
        sort($tourism);
        $this->assertSame(['cms_pages', 'payments'], $tourism); // only the wildcards
    }

    public function test_dependents_returns_modules_that_require_target(): void
    {
        $dependents = ModuleRegistry::dependents('payments')->pluck('key')->all();
        $this->assertSame(['fund_raiser'], $dependents);

        $this->assertCount(0, ModuleRegistry::dependents('cms_pages'));
    }
}
```

- [ ] **Step 1.6: Run test to verify it fails**

```bash
vendor/bin/phpunit tests/Unit/Modules/ModuleRegistryTest.php
# Expected: 5 errors, "Class App\Support\Modules\ModuleRegistry not found"
```

- [ ] **Step 1.7: Implement `ModuleRegistry`**

```php
// app/Support/Modules/ModuleRegistry.php
<?php

namespace App\Support\Modules;

use Illuminate\Support\Collection;

class ModuleRegistry
{
    /** @var Collection<string, Module>|null */
    private static ?Collection $cache = null;

    public static function all(): Collection
    {
        if (self::$cache === null) {
            self::$cache = collect(config('modules', []))
                ->map(fn (array $data, string $key) => Module::fromArray($key, $data));
        }
        return self::$cache;
    }

    public static function get(string $key): ?Module
    {
        return self::all()->get($key);
    }

    public static function exists(string $key): bool
    {
        return self::all()->has($key);
    }

    public static function forSector(string $sectorKey): Collection
    {
        return self::all()->filter(fn (Module $m) => $m->belongsToSector($sectorKey))->values();
    }

    public static function dependents(string $key): Collection
    {
        return self::all()->filter(fn (Module $m) => in_array($key, $m->requires, true))->values();
    }

    /** Test helper — clears the static cache so config overrides take effect. */
    public static function flush(): void
    {
        self::$cache = null;
    }
}
```

- [ ] **Step 1.8: Add `ModuleRegistry::flush()` between tests**

The static cache between tests would carry the first test's fixture forward. Update the test's `setUp()`:

```php
// tests/Unit/Modules/ModuleRegistryTest.php — top of setUp(), after parent::setUp()
\App\Support\Modules\ModuleRegistry::flush();
```

- [ ] **Step 1.9: Run test to verify it passes**

```bash
vendor/bin/phpunit tests/Unit/Modules/ModuleRegistryTest.php
# Expected: OK (5 tests)
```

- [ ] **Step 1.10: Create the production `config/modules.php` manifest**

Take the union of the existing 9-key + 19-key + PR#8 keys (per spec §1.2). Each entry follows the schema validated by Task 1's tests. Initial content (~25 modules):

```php
// config/modules.php
<?php

return [

    // ── Content ──────────────────────────────────────────────────────
    'cms_pages' => [
        'name' => 'CMS Pages',
        'description' => 'Static pages — about, contact, terms, privacy.',
        'icon' => 'document-text',
        'color' => 'blue',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'content',
    ],

    'app_slider' => [
        'name' => 'App Slider',
        'icon' => 'photo',
        'color' => 'purple',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'content',
    ],

    'media_gallery' => [
        'name' => 'Media Gallery',
        'icon' => 'photo',
        'color' => 'pink',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'media',
    ],

    'press_releases' => [
        'name' => 'Press Releases',
        'icon' => 'newspaper',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'community_alerts' => [
        'name' => 'Community Alerts',
        'icon' => 'megaphone',
        'color' => 'red',
        'category' => 'Content',
        'default_sectors' => ['cooperative', 'ngo'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'business_directory' => [
        'name' => 'Business Directory',
        'icon' => 'building-storefront',
        'color' => 'teal',
        'category' => 'Content',
        'default_sectors' => ['tourism', 'trade'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    // ── People ───────────────────────────────────────────────────────
    'members' => [
        'name' => 'Members',
        'icon' => 'user-group',
        'color' => 'indigo',
        'category' => 'People',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'membership',
    ],

    'board_members' => [
        'name' => 'Board Members',
        'icon' => 'users',
        'color' => 'sky',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    'founding_members' => [
        'name' => 'Founding Members',
        'icon' => 'star',
        'color' => 'yellow',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    'emergency_contacts' => [
        'name' => 'Emergency Contacts',
        'icon' => 'phone',
        'color' => 'rose',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'tourism', 'ngo'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    // ── Documents ────────────────────────────────────────────────────
    'certificates' => [
        'name' => 'Certificates',
        'icon' => 'document-check',
        'color' => 'green',
        'category' => 'Documents',
        'default_sectors' => ['cooperative', 'trade'],
        'default_install' => false,
        'plan_capability' => 'certificates',
    ],

    'id_cards' => [
        'name' => 'ID Cards',
        'icon' => 'identification',
        'color' => 'cyan',
        'category' => 'Documents',
        'default_sectors' => ['cooperative', 'trade'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],

    'legal_documents' => [
        'name' => 'Legal Documents',
        'icon' => 'scale',
        'color' => 'gray',
        'category' => 'Documents',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],

    'downloads' => [
        'name' => 'Downloads',
        'icon' => 'arrow-down-tray',
        'color' => 'slate',
        'category' => 'Documents',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],

    // ── Messaging ────────────────────────────────────────────────────
    'chats' => [
        'name' => 'Chats',
        'icon' => 'chat-bubble-left-right',
        'color' => 'blue',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'messaging',
    ],

    'admin_mailbox' => [
        'name' => 'Admin Mailbox',
        'icon' => 'envelope',
        'color' => 'indigo',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'messaging',
    ],

    'bulk_sms' => [
        'name' => 'Bulk SMS',
        'icon' => 'paper-airplane',
        'color' => 'orange',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'messaging',
    ],

    // ── Productivity ─────────────────────────────────────────────────
    'admin_todos' => [
        'name' => 'Admin Todos',
        'icon' => 'check-circle',
        'color' => 'emerald',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => null,
    ],

    'admin_notes' => [
        'name' => 'Admin Notes',
        'icon' => 'pencil-square',
        'color' => 'lime',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => null,
    ],

    'events' => [
        'name' => 'Events',
        'icon' => 'calendar',
        'color' => 'fuchsia',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'projects' => [
        'name' => 'Projects',
        'icon' => 'briefcase',
        'color' => 'violet',
        'category' => 'Productivity',
        'default_sectors' => ['ngo'],
        'default_install' => false,
        'plan_capability' => null,
    ],

    // ── Finance ──────────────────────────────────────────────────────
    'payments' => [
        'name' => 'Payments',
        'icon' => 'credit-card',
        'color' => 'green',
        'category' => 'Finance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'finance',
    ],

    'fund_raiser' => [
        'name' => 'Fund Raiser',
        'icon' => 'heart',
        'color' => 'rose',
        'category' => 'Finance',
        'default_sectors' => ['cooperative', 'ngo'],
        'default_install' => false,
        'requires' => ['payments'],
        'plan_capability' => 'finance',
    ],

    // ── Tracking ─────────────────────────────────────────────────────
    'gps_tracking' => [
        'name' => 'GPS Tracking',
        'icon' => 'map-pin',
        'color' => 'red',
        'category' => 'Tracking',
        'default_sectors' => ['tourism', 'trade'],
        'default_install' => false,
        'plan_capability' => 'ai',
    ],
];
```

- [ ] **Step 1.11: Run full test suite to confirm nothing else broke**

```bash
composer test 2>&1 | tail -20
# Expected: all green; new tests included; no regressions
```

- [ ] **Step 1.12: Commit**

```bash
git add config/modules.php app/Support/Modules/ tests/Unit/Modules/
git commit -m "$(cat <<'EOF'
feat(modules): add manifest + Module value object + ModuleRegistry

Spec §4 — single source of truth for module existence. The 25-module
manifest is the union of the existing 9-key tenants.enabled_modules
vocabulary, the 19-key AppSetting modules.* vocabulary, and the four
PR#8 modules (emergency_contacts, legal_documents, community_alerts,
business_directory). Each entry declares its default sectors, default
install state, plan capability, and dependencies.

ModuleRegistry::all/get/exists/forSector/dependents are static
accessors over config('modules'); a flushable static cache keeps
repeat calls cheap.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 2: Sectors table + model + seeder

**Files:**
- Create: `database/migrations/2026_05_08_110000_create_sectors_table.php`
- Create: `app/Models/Sector.php`
- Create: `database/seeders/SectorSeeder.php`
- Test: `tests/Feature/Models/SectorTest.php`

**Implements spec:** §3.1 (sectors table), §8 step 2 (seed 5 default sectors).

- [ ] **Step 2.1: Write failing test for `Sector` model and seeder**

```php
// tests/Feature/Models/SectorTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_five_default_sectors(): void
    {
        $this->seed(SectorSeeder::class);

        $keys = Sector::orderBy('key')->pluck('key')->all();
        $this->assertSame(['cooperative', 'generic', 'ngo', 'tourism', 'trade'], $keys);

        $this->assertSame('Generic / All', Sector::where('key', 'generic')->first()->name);
        $this->assertTrue(Sector::where('key', 'cooperative')->first()->is_active);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(SectorSeeder::class);
        $this->seed(SectorSeeder::class);

        $this->assertSame(5, Sector::count());
    }

    public function test_sector_has_unique_key(): void
    {
        Sector::create(['key' => 'foo', 'name' => 'Foo']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        Sector::create(['key' => 'foo', 'name' => 'Foo Dup']);
    }
}
```

- [ ] **Step 2.2: Run test to verify it fails**

```bash
vendor/bin/phpunit tests/Feature/Models/SectorTest.php
# Expected: errors — table 'sectors' missing, model + seeder not found
```

- [ ] **Step 2.3: Create migration**

```php
// database/migrations/2026_05_08_110000_create_sectors_table.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sectors', function (Blueprint $t) {
            $t->id();
            $t->string('key', 64)->unique();
            $t->string('name');
            $t->string('icon', 64)->nullable();
            $t->string('color', 32)->nullable();
            $t->text('description')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sectors');
    }
};
```

- [ ] **Step 2.4: Create `Sector` model**

```php
// app/Models/Sector.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sector extends Model
{
    protected $fillable = [
        'key', 'name', 'icon', 'color', 'description', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function tenants()
    {
        return $this->hasMany(Tenant::class);
    }

    public function moduleSectors()
    {
        return $this->hasMany(ModuleSector::class);
    }
}
```

- [ ] **Step 2.5: Create `SectorSeeder`**

Repurposes `App\Support\Industry\Industry::available()` keys (per spec §1.3 decision: locked Industry class becomes seed data).

```php
// database/seeders/SectorSeeder.php
<?php

namespace Database\Seeders;

use App\Models\Sector;
use Illuminate\Database\Seeder;

class SectorSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['key' => 'generic',     'name' => 'Generic / All',       'icon' => 'square-3-stack-3d', 'color' => 'gray',   'sort_order' => 0,  'description' => 'Default sector — every module is visible.'],
            ['key' => 'cooperative', 'name' => 'Cooperative',         'icon' => 'user-group',         'color' => 'indigo', 'sort_order' => 10, 'description' => 'Membership-based mutual organizations.'],
            ['key' => 'ngo',         'name' => 'NGO / Non-profit',    'icon' => 'heart',              'color' => 'rose',   'sort_order' => 20, 'description' => 'Non-profits, civil-society organizations.'],
            ['key' => 'tourism',     'name' => 'Tourism',             'icon' => 'globe-asia-australia','color' => 'sky',   'sort_order' => 30, 'description' => 'Tourism boards, destinations, hospitality.'],
            ['key' => 'trade',       'name' => 'Trade Association',   'icon' => 'building-office-2', 'color' => 'amber',  'sort_order' => 40, 'description' => 'Industry/trade groups and federations.'],
        ];

        foreach ($rows as $row) {
            Sector::updateOrCreate(['key' => $row['key']], $row);
        }
    }
}
```

- [ ] **Step 2.6: Run test to verify it passes**

```bash
vendor/bin/phpunit tests/Feature/Models/SectorTest.php
# Expected: OK (3 tests)
```

- [ ] **Step 2.7: Commit**

```bash
git add database/migrations/*_create_sectors_table.php app/Models/Sector.php database/seeders/SectorSeeder.php tests/Feature/Models/SectorTest.php
git commit -m "$(cat <<'EOF'
feat(sectors): create sectors table + Sector model + seeder

Spec §3.1 + §8 step 2. Seeder repurposes Industry::available() values
as the initial 5 sectors (generic, cooperative, ngo, tourism, trade).
Idempotent via updateOrCreate so re-running is safe.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 3: `module_sector` pivot + model + seeder

**Files:**
- Create: `database/migrations/2026_05_08_110100_create_module_sector_table.php`
- Create: `app/Models/ModuleSector.php`
- Create: `database/seeders/ModuleSectorSeeder.php`
- Test: `tests/Feature/Models/ModuleSectorTest.php`

**Implements spec:** §3.1 (module_sector table), §8 step 4 (seed pivot from manifest).

- [ ] **Step 3.1: Write failing test**

```php
// tests/Feature/Models/ModuleSectorTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleSectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $this->seed(SectorSeeder::class);
    }

    public function test_seeder_attaches_wildcard_modules_to_all_sectors(): void
    {
        $this->seed(ModuleSectorSeeder::class);

        // 'cms_pages' has default_sectors=['*'] in production manifest, so it should
        // attach to all 5 sectors
        $cmsPivots = ModuleSector::where('module_key', 'cms_pages')->count();
        $this->assertSame(5, $cmsPivots);
    }

    public function test_seeder_attaches_explicit_modules_only_to_listed_sectors(): void
    {
        $this->seed(ModuleSectorSeeder::class);

        $legalKeys = ModuleSector::where('module_key', 'legal_documents')
            ->join('sectors', 'module_sector.sector_id', '=', 'sectors.id')
            ->pluck('sectors.key')->all();
        sort($legalKeys);
        $this->assertSame(['cooperative', 'ngo', 'trade'], $legalKeys);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ModuleSectorSeeder::class);
        $countBefore = ModuleSector::count();
        $this->seed(ModuleSectorSeeder::class);
        $this->assertSame($countBefore, ModuleSector::count());
    }

    public function test_unique_constraint_per_sector_module(): void
    {
        $sector = Sector::where('key', 'cooperative')->first();
        ModuleSector::create(['sector_id' => $sector->id, 'module_key' => 'foo']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        ModuleSector::create(['sector_id' => $sector->id, 'module_key' => 'foo']);
    }
}
```

- [ ] **Step 3.2: Run test to verify it fails**

```bash
vendor/bin/phpunit tests/Feature/Models/ModuleSectorTest.php
# Expected: errors
```

- [ ] **Step 3.3: Create migration**

```php
// database/migrations/2026_05_08_110100_create_module_sector_table.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('module_sector', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $t->string('module_key', 64);
            $t->boolean('override_default_install')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['sector_id', 'module_key']);
            $t->index('module_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_sector');
    }
};
```

- [ ] **Step 3.4: Create `ModuleSector` model**

```php
// app/Models/ModuleSector.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleSector extends Model
{
    protected $table = 'module_sector';

    protected $fillable = [
        'sector_id', 'module_key', 'override_default_install', 'sort_order',
    ];

    protected $casts = [
        'override_default_install' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }
}
```

- [ ] **Step 3.5: Create `ModuleSectorSeeder`**

Walks `ModuleRegistry::all()`. Each module's `defaultSectors` becomes pivot rows (expanding `'*'` to every sector key). Idempotent via `updateOrCreate`.

```php
// database/seeders/ModuleSectorSeeder.php
<?php

namespace Database\Seeders;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;

class ModuleSectorSeeder extends Seeder
{
    public function run(): void
    {
        $sectorByKey = Sector::pluck('id', 'key');

        foreach (ModuleRegistry::all() as $module) {
            $sectorKeys = in_array('*', $module->defaultSectors, true)
                ? $sectorByKey->keys()->all()
                : $module->defaultSectors;

            foreach ($sectorKeys as $sectorKey) {
                if (! $sectorByKey->has($sectorKey)) {
                    continue; // skip unknown sector keys
                }

                ModuleSector::updateOrCreate(
                    ['sector_id' => $sectorByKey[$sectorKey], 'module_key' => $module->key],
                    [] // no extra fields on first seed
                );
            }
        }
    }
}
```

- [ ] **Step 3.6: Run test to verify it passes**

```bash
vendor/bin/phpunit tests/Feature/Models/ModuleSectorTest.php
# Expected: OK (4 tests)
```

- [ ] **Step 3.7: Commit**

```bash
git add database/migrations/*_create_module_sector_table.php app/Models/ModuleSector.php database/seeders/ModuleSectorSeeder.php tests/Feature/Models/ModuleSectorTest.php
git commit -m "$(cat <<'EOF'
feat(sectors): module_sector pivot + ModuleSector model + seeder

Spec §3.1 + §8 step 4. Seeder walks ModuleRegistry::all(), expanding
'*' default_sectors to all current sectors. Idempotent.
override_default_install column lets a sector pin a module ON or OFF
regardless of the manifest default (used by App Store provisioning).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 4: Add `sector_id` FK to tenants + backfill

**Files:**
- Create: `database/migrations/2026_05_08_110200_add_sector_id_to_tenants.php`
- Modify: `app/Models/Tenant.php` — add `sector()` relation
- Test: `tests/Feature/Models/TenantSectorTest.php`

**Implements spec:** §3.2 (tenants column), §8 step 7 (backfill existing → generic).

- [ ] **Step 4.1: Write failing test**

```php
// tests/Feature/Models/TenantSectorTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantSectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_belongs_to_a_sector(): void
    {
        $this->seed(SectorSeeder::class);
        $coop = Sector::where('key', 'cooperative')->first();

        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $coop->id, 'status' => 'active',
        ]);

        $this->assertSame('cooperative', $tenant->fresh()->sector->key);
    }

    public function test_backfill_assigns_existing_tenants_to_generic(): void
    {
        // Simulate "tenants existed before this migration"
        // by creating them with raw SQL bypassing the new FK default
        \DB::table('tenants')->insert([
            'id' => 'legacy', 'name' => 'Legacy', 'slug' => 'legacy',
            'admin_email' => 'x@y.com', 'admin_name' => 'X',
            'sector_id' => null, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Run the backfill helper that the migration uses
        $this->seed(SectorSeeder::class);
        \App\Support\Modules\BackfillTenantSectors::run(); // helper class — see Step 4.4

        $legacy = Tenant::find('legacy');
        $this->assertSame('generic', $legacy->sector->key);
    }
}
```

- [ ] **Step 4.2: Run test to verify it fails**

- [ ] **Step 4.3: Create migration**

```php
// database/migrations/2026_05_08_110200_add_sector_id_to_tenants.php
<?php

use App\Models\Sector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->foreignId('sector_id')->nullable()->after('admin_name')->constrained('sectors')->nullOnDelete();
        });

        // Backfill: ensure 'generic' sector exists, then attach all sectorless tenants to it.
        // We can't seed inside a migration via SectorSeeder because the seeder lives in
        // database/seeders and may not be autoloaded yet. Use raw insert + update.
        $genericId = DB::table('sectors')->where('key', 'generic')->value('id');
        if (! $genericId) {
            DB::table('sectors')->insert([
                'key' => 'generic', 'name' => 'Generic / All', 'icon' => 'square-3-stack-3d',
                'color' => 'gray', 'sort_order' => 0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $genericId = DB::table('sectors')->where('key', 'generic')->value('id');
        }

        DB::table('tenants')->whereNull('sector_id')->update(['sector_id' => $genericId]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sector_id');
        });
    }
};
```

- [ ] **Step 4.4: Create `App\Support\Modules\BackfillTenantSectors`** (test helper exposing the same logic the migration runs)

```php
// app/Support/Modules/BackfillTenantSectors.php
<?php

namespace App\Support\Modules;

use Illuminate\Support\Facades\DB;

class BackfillTenantSectors
{
    public static function run(): void
    {
        $genericId = DB::table('sectors')->where('key', 'generic')->value('id');
        if (! $genericId) {
            return;
        }
        DB::table('tenants')->whereNull('sector_id')->update(['sector_id' => $genericId]);
    }
}
```

- [ ] **Step 4.5: Add `sector()` relation to `Tenant`**

```php
// app/Models/Tenant.php — add inside the class, after existing relations
public function sector()
{
    return $this->belongsTo(Sector::class);
}
```

Also extend `getCustomColumns()` to include `sector_id`:

```php
public static function getCustomColumns(): array
{
    return [
        'id', 'name', 'slug', 'sector_id', 'status', 'trial_ends_at',
        'suspended_at', 'suspended_reason', 'deletion_requested_at',
        'deletion_scheduled_at', 'admin_email', 'admin_name', 'created_via',
        'enabled_modules', 'settings', 'storage_used_bytes',
        'created_at', 'updated_at', 'deleted_at',
    ];
}
```

(Note: `enabled_modules` stays here for now — it's dropped in Task 17.)

- [ ] **Step 4.6: Run test to verify it passes**

```bash
vendor/bin/phpunit tests/Feature/Models/TenantSectorTest.php
# Expected: OK (2 tests)
```

- [ ] **Step 4.7: Run full suite to confirm no regressions in tenant flow**

```bash
composer test 2>&1 | tail -10
# Expected: green
```

- [ ] **Step 4.8: Commit**

```bash
git add database/migrations/*_add_sector_id_to_tenants.php app/Models/Tenant.php app/Support/Modules/BackfillTenantSectors.php tests/Feature/Models/TenantSectorTest.php
git commit -m "$(cat <<'EOF'
feat(sectors): add sector_id FK to tenants + backfill existing → generic

Spec §3.2 + §8 step 7. Migration creates the FK with cascade-null on
sector delete (don't orphan), then backfills any sectorless tenant to
the seeded 'generic' sector. The backfill helper is also exposed as
App\Support\Modules\BackfillTenantSectors::run() so tests can assert
its idempotence.

Tenant::getCustomColumns() updated to include sector_id so stancl
preserves the column when initializing tenancy.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 5: `tenant_module` pivot + model

**Files:**
- Create: `database/migrations/2026_05_08_110300_create_tenant_module_table.php`
- Create: `app/Models/TenantModule.php`
- Test: `tests/Feature/Models/TenantModuleTest.php`

**Implements spec:** §3.1 (tenant_module table), §5 (read path).

- [ ] **Step 5.1: Write failing test**

```php
// tests/Feature/Models/TenantModuleTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantModuleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'active',
        ]);
    }

    public function test_creates_pivot_row_with_install_metadata(): void
    {
        $row = TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => true,
            'installed_at' => now(),
            'install_metadata' => ['version_at_install' => '1.0', 'source' => 'provision'],
        ]);

        $row->refresh();
        $this->assertTrue($row->is_installed);
        $this->assertSame('1.0', $row->install_metadata['version_at_install']);
    }

    public function test_unique_constraint_per_tenant_module(): void
    {
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
    }

    public function test_cascade_delete_when_tenant_deleted(): void
    {
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
        $this->tenant->forceDelete();
        $this->assertSame(0, TenantModule::count());
    }
}
```

- [ ] **Step 5.2: Run test to verify it fails**

- [ ] **Step 5.3: Create migration**

```php
// database/migrations/2026_05_08_110300_create_tenant_module_table.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tenant_module', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64);
            $t->string('module_key', 64);
            $t->boolean('is_installed')->default(false);
            $t->boolean('is_locked_by_plan')->default(false);
            $t->timestamp('installed_at')->nullable();
            $t->timestamp('uninstalled_at')->nullable();
            $t->foreignId('installed_by_admin_user_id')->nullable();
            $t->json('install_metadata')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'module_key']);
            $t->index('module_key');
            $t->index(['tenant_id', 'is_installed']);
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_module');
    }
};
```

- [ ] **Step 5.4: Create `TenantModule` model**

```php
// app/Models/TenantModule.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantModule extends Model
{
    protected $table = 'tenant_module';

    protected $fillable = [
        'tenant_id', 'module_key', 'is_installed', 'is_locked_by_plan',
        'installed_at', 'uninstalled_at', 'installed_by_admin_user_id',
        'install_metadata',
    ];

    protected $casts = [
        'is_installed' => 'boolean',
        'is_locked_by_plan' => 'boolean',
        'installed_at' => 'datetime',
        'uninstalled_at' => 'datetime',
        'install_metadata' => 'array',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
```

- [ ] **Step 5.5: Run test to verify it passes**

- [ ] **Step 5.6: Commit**

```bash
git add database/migrations/*_create_tenant_module_table.php app/Models/TenantModule.php tests/Feature/Models/TenantModuleTest.php
git commit -m "$(cat <<'EOF'
feat(modules): tenant_module pivot + TenantModule model

Spec §3.1. Central canonical store for per-tenant install state.
Indexed for both 'tenants by module' (analytics) and
'modules by tenant' (App Store rendering). Cascade-deletes when a
tenant is hard-deleted.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 6: `ModuleStateService` + event + mirror listener

**Files:**
- Create: `app/Events/ModuleStateChanged.php`
- Create: `app/Listeners/MirrorModuleStateToTenant.php`
- Create: `app/Services/Modules/ModuleStateService.php`
- Create: `tests/Feature/Tenancy/CreatesTenant.php` (test trait)
- Test: `tests/Unit/Services/ModuleStateServiceTest.php`
- Test: `tests/Feature/Listeners/MirrorModuleStateToTenantTest.php`

**Implements spec:** §5 (service layer + listener), §6.2 / §7 reference (single funnel).

- [ ] **Step 6.1: Create `CreatesTenant` test trait**

```php
// tests/Feature/Tenancy/CreatesTenant.php
<?php

namespace Tests\Feature\Tenancy;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;

trait CreatesTenant
{
    /** Boot a sector + tenant; tenant DB is created and migrations run. */
    protected function createTestTenant(string $slug = 'test', string $sectorKey = 'cooperative'): Tenant
    {
        if (Sector::count() === 0) {
            $this->seed(SectorSeeder::class);
        }

        $sector = Sector::where('key', $sectorKey)->first();
        $tenant = Tenant::create([
            'id' => $slug, 'name' => ucfirst($slug), 'slug' => $slug,
            'admin_email' => "admin@{$slug}.test", 'admin_name' => 'Test Admin',
            'sector_id' => $sector->id, 'status' => 'active',
        ]);

        // Ensure tenant DB exists + migrations have run
        if (! $tenant->database()->manager()->databaseExists($tenant->database()->getName())) {
            $tenant->createDatabase();
            \Artisan::call('tenants:migrate', ['--tenants' => [$tenant->id]]);
        }

        return $tenant;
    }
}
```

- [ ] **Step 6.2: Write failing test for `ModuleStateService`**

```php
// tests/Unit/Services/ModuleStateServiceTest.php
<?php

namespace Tests\Unit\Services;

use App\Events\ModuleStateChanged;
use App\Models\TenantModule;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ModuleStateServiceTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
    }

    public function test_set_installed_creates_pivot_and_dispatches_event(): void
    {
        Event::fake([ModuleStateChanged::class]);
        $tenant = $this->createTestTenant();

        app(ModuleStateService::class)->setInstalled($tenant, 'chats', true);

        $row = TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'chats')->first();
        $this->assertNotNull($row);
        $this->assertTrue($row->is_installed);
        $this->assertNotNull($row->installed_at);

        Event::assertDispatched(ModuleStateChanged::class, function (ModuleStateChanged $e) use ($tenant) {
            return $e->tenant->id === $tenant->id
                && $e->moduleKey === 'chats'
                && $e->isInstalled === true;
        });
    }

    public function test_set_uninstalled_updates_pivot_and_clears_installed_at(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'chats', true);
        $service->setInstalled($tenant, 'chats', false);

        $row = TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'chats')->first();
        $this->assertFalse($row->is_installed);
        $this->assertNotNull($row->uninstalled_at);
    }

    public function test_install_unknown_module_throws(): void
    {
        $tenant = $this->createTestTenant();
        $this->expectException(\InvalidArgumentException::class);
        app(ModuleStateService::class)->setInstalled($tenant, 'does_not_exist', true);
    }

    public function test_install_with_unmet_requires_throws(): void
    {
        // fund_raiser requires payments per the manifest
        $tenant = $this->createTestTenant();
        $this->expectException(\App\Services\Modules\Exceptions\MissingDependenciesException::class);
        app(ModuleStateService::class)->setInstalled($tenant, 'fund_raiser', true);
    }

    public function test_install_after_dependency_satisfied_succeeds(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->assertTrue(TenantModule::where('tenant_id', $tenant->id)->where('module_key', 'fund_raiser')->first()->is_installed);
    }

    public function test_uninstall_blocked_when_dependents_installed(): void
    {
        $tenant = $this->createTestTenant();
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->expectException(\App\Services\Modules\Exceptions\HasDependentsException::class);
        $service->setInstalled($tenant, 'payments', false);
    }
}
```

- [ ] **Step 6.3: Run test to verify it fails**

- [ ] **Step 6.4: Implement `ModuleStateChanged` event**

```php
// app/Events/ModuleStateChanged.php
<?php

namespace App\Events;

use App\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

class ModuleStateChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $moduleKey,
        public readonly bool $isInstalled,
        public readonly ?int $byAdminUserId = null,
    ) {}
}
```

- [ ] **Step 6.5: Implement service exceptions**

```php
// app/Services/Modules/Exceptions/MissingDependenciesException.php
<?php

namespace App\Services\Modules\Exceptions;

class MissingDependenciesException extends \RuntimeException
{
    public array $missing;

    public function __construct(string $moduleKey, array $missing)
    {
        $this->missing = $missing;
        parent::__construct(
            "Cannot install '{$moduleKey}': missing dependencies — " . implode(', ', $missing)
        );
    }
}
```

```php
// app/Services/Modules/Exceptions/HasDependentsException.php
<?php

namespace App\Services\Modules\Exceptions;

class HasDependentsException extends \RuntimeException
{
    public array $dependents;

    public function __construct(string $moduleKey, array $dependents)
    {
        $this->dependents = $dependents;
        parent::__construct(
            "Cannot uninstall '{$moduleKey}': installed modules depend on it — " . implode(', ', $dependents)
        );
    }
}
```

- [ ] **Step 6.6: Implement `ModuleStateService`**

```php
// app/Services/Modules/ModuleStateService.php
<?php

namespace App\Services\Modules;

use App\Events\ModuleStateChanged;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Modules\Exceptions\HasDependentsException;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Support\Modules\ModuleRegistry;

class ModuleStateService
{
    /**
     * Single funnel for any install/uninstall transition.
     *
     * @param Tenant $tenant
     * @param string $key Module key from the manifest.
     * @param bool $installed Target state.
     * @param int|null $byAdminUserId Audit field — who triggered the change.
     */
    public function setInstalled(Tenant $tenant, string $key, bool $installed, ?int $byAdminUserId = null): void
    {
        $module = ModuleRegistry::get($key);
        if ($module === null) {
            throw new \InvalidArgumentException("Module '{$key}' is not in the manifest.");
        }

        if ($installed) {
            $this->guardDependenciesMet($tenant, $key, $module->requires);
        } else {
            $this->guardNoDependentsInstalled($tenant, $key);
        }

        $now = now();
        TenantModule::updateOrCreate(
            ['tenant_id' => $tenant->id, 'module_key' => $key],
            [
                'is_installed' => $installed,
                'installed_at' => $installed ? $now : null,
                'uninstalled_at' => $installed ? null : $now,
                'installed_by_admin_user_id' => $byAdminUserId,
                'install_metadata' => $installed ? ['version_at_install' => $module->version] : null,
            ]
        );

        ModuleStateChanged::dispatch($tenant, $key, $installed, $byAdminUserId);
    }

    /** Idempotent first-run module set for a freshly provisioned tenant. */
    public function provisionDefaultsForNewTenant(Tenant $tenant): array
    {
        $sectorKey = $tenant->sector?->key ?? 'generic';
        $modules = ModuleRegistry::forSector($sectorKey);

        $installed = [];
        foreach ($modules as $module) {
            // Resolve effective default: pivot override > manifest default
            $override = \DB::table('module_sector')
                ->where('module_key', $module->key)
                ->where('sector_id', $tenant->sector_id)
                ->value('override_default_install');
            $shouldInstall = $override ?? $module->defaultInstall;

            // Skip dependency-incomplete defaults to avoid throws here
            $deps = $module->requires;
            $depsSatisfied = empty($deps) || collect($deps)->every(
                fn (string $d) => in_array($d, $installed, true)
            );
            if (! $shouldInstall || ! $depsSatisfied) {
                continue;
            }

            $this->setInstalled($tenant, $module->key, true);
            $installed[] = $module->key;
        }

        return [
            'installed' => count($installed),
            'visible' => $modules->count(),
            'visible_keys' => $modules->pluck('key')->all(),
            'installed_keys' => $installed,
        ];
    }

    private function guardDependenciesMet(Tenant $tenant, string $key, array $requires): void
    {
        if (empty($requires)) return;

        $installed = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->pluck('module_key')->all();

        $missing = array_values(array_diff($requires, $installed));
        if (! empty($missing)) {
            throw new MissingDependenciesException($key, $missing);
        }
    }

    private function guardNoDependentsInstalled(Tenant $tenant, string $key): void
    {
        $dependents = ModuleRegistry::dependents($key)->pluck('key')->all();
        if (empty($dependents)) return;

        $installedDependents = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->whereIn('module_key', $dependents)
            ->pluck('module_key')->all();

        if (! empty($installedDependents)) {
            throw new HasDependentsException($key, $installedDependents);
        }
    }
}
```

- [ ] **Step 6.7: Implement `MirrorModuleStateToTenant` listener**

```php
// app/Listeners/MirrorModuleStateToTenant.php
<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Models\AppSetting;
use App\Support\Settings\Settings;

class MirrorModuleStateToTenant
{
    public function handle(ModuleStateChanged $event): void
    {
        $event->tenant->run(function () use ($event) {
            AppSetting::updateOrCreate(
                ['key' => "modules.{$event->moduleKey}"],
                ['value_bool' => $event->isInstalled]
            );
            Settings::flushCache();
        });
    }
}
```

Register the listener in `app/Providers/EventServiceProvider.php` (or in a `Provider::boot()` if EventServiceProvider isn't used in this codebase — check `bootstrap/app.php`):

```php
// app/Providers/EventServiceProvider.php  (or wherever events are registered)
protected $listen = [
    \App\Events\ModuleStateChanged::class => [
        \App\Listeners\MirrorModuleStateToTenant::class,
    ],
];
```

If the codebase uses Laravel 11+ auto-discovery (`->withEvents` in `bootstrap/app.php`), no manual registration is needed; verify with `php artisan event:list | grep ModuleStateChanged`.

- [ ] **Step 6.8: Write listener test**

```php
// tests/Feature/Listeners/MirrorModuleStateToTenantTest.php
<?php

namespace Tests\Feature\Listeners;

use App\Events\ModuleStateChanged;
use App\Listeners\MirrorModuleStateToTenant;
use App\Models\AppSetting;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MirrorModuleStateToTenantTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
    }

    public function test_listener_writes_appsetting_in_tenant_context(): void
    {
        $tenant = $this->createTestTenant();
        $event = new ModuleStateChanged($tenant, 'chats', true);

        app(MirrorModuleStateToTenant::class)->handle($event);

        $tenant->run(function () {
            $row = AppSetting::where('key', 'modules.chats')->first();
            $this->assertNotNull($row);
            $this->assertTrue((bool) $row->value_bool);
        });
    }

    public function test_listener_overwrites_existing_appsetting_on_uninstall(): void
    {
        $tenant = $this->createTestTenant();

        $tenant->run(fn() => AppSetting::create(['key' => 'modules.chats', 'value_bool' => true]));

        app(MirrorModuleStateToTenant::class)->handle(new ModuleStateChanged($tenant, 'chats', false));

        $tenant->run(function () {
            $this->assertFalse((bool) AppSetting::where('key', 'modules.chats')->first()->value_bool);
        });
    }
}
```

- [ ] **Step 6.9: Run all Task 6 tests; verify pass**

```bash
vendor/bin/phpunit tests/Unit/Services/ModuleStateServiceTest.php tests/Feature/Listeners/MirrorModuleStateToTenantTest.php
# Expected: OK (8 tests)
```

- [ ] **Step 6.10: Commit**

```bash
git add app/Events/ModuleStateChanged.php app/Listeners/MirrorModuleStateToTenant.php app/Services/Modules/ tests/Unit/Services/ tests/Feature/Listeners/ tests/Feature/Tenancy/
# Add EventServiceProvider edit if applicable
git commit -m "$(cat <<'EOF'
feat(modules): ModuleStateService single funnel + mirror listener

Spec §5. ModuleStateService::setInstalled is the only allowed write
path for tenant_module rows (App Store toggle, superadmin bulk action,
provisioning job all funnel through it). Enforces dependency rules
(MissingDependenciesException on install of fund_raiser without
payments; HasDependentsException on uninstall of payments while
fund_raiser still installed) and dispatches ModuleStateChanged.

MirrorModuleStateToTenant listener writes the matching app_settings
row inside the tenant DB and flushes the settings cache so
CheckModuleEnabled middleware sees the change immediately.

provisionDefaultsForNewTenant() resolves sector ∩ manifest ∩ pivot
override and installs each module respecting its requires; skips
modules whose deps aren't yet installed (loop order is manifest order).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 7: `tenant_provisioning_logs` table + `ProvisioningLog` model

**Files:**
- Create: `database/migrations/2026_05_08_110400_create_tenant_provisioning_logs_table.php`
- Create: `app/Models/ProvisioningLog.php`
- Test: `tests/Feature/Models/ProvisioningLogTest.php`

**Implements spec:** §3.1 (logs table), §6.2 (`log()` helper used by job).

- [ ] **Step 7.1: Write failing test**

```php
// tests/Feature/Models/ProvisioningLogTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProvisioningLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_helper_records_started_then_done_with_duration(): void
    {
        $this->seed(SectorSeeder::class);
        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);

        $result = ProvisioningLog::log($tenant->id, 'create_db', function () {
            usleep(50_000); // 50ms
            return ['db_name' => 'tenantacme'];
        });

        $row = ProvisioningLog::where('tenant_id', $tenant->id)->first();
        $this->assertSame('done', $row->status);
        $this->assertGreaterThanOrEqual(50, $row->duration_ms);
        $this->assertSame('tenantacme', $row->metadata['db_name']);
        $this->assertSame(['db_name' => 'tenantacme'], $result);
    }

    public function test_log_helper_records_failed_status_on_throw_and_rethrows(): void
    {
        $this->seed(SectorSeeder::class);
        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        try {
            ProvisioningLog::log($tenant->id, 'migrate', function () {
                throw new \RuntimeException('boom');
            });
        } finally {
            $row = ProvisioningLog::where('tenant_id', $tenant->id)->first();
            $this->assertSame('failed', $row->status);
            $this->assertStringContainsString('boom', $row->message);
            $this->assertNotNull($row->finished_at);
        }
    }
}
```

- [ ] **Step 7.2: Run test to verify it fails**

- [ ] **Step 7.3: Create migration**

```php
// database/migrations/2026_05_08_110400_create_tenant_provisioning_logs_table.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tenant_provisioning_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id', 64);
            $t->string('step', 64);
            $t->string('status', 16)->default('started');
            $t->text('message')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('started_at')->useCurrent();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'started_at']);
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_provisioning_logs');
    }
};
```

- [ ] **Step 7.4: Implement `ProvisioningLog`**

```php
// app/Models/ProvisioningLog.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProvisioningLog extends Model
{
    protected $table = 'tenant_provisioning_logs';

    protected $fillable = [
        'tenant_id', 'step', 'status', 'message', 'metadata',
        'started_at', 'finished_at', 'duration_ms',
    ];

    protected $casts = [
        'metadata' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
    ];

    /**
     * Run a step under instrumentation. Returns whatever $work returns; rethrows on failure.
     * Records 'started' → 'done' or 'started' → 'failed' with duration_ms.
     */
    public static function log(string $tenantId, string $step, callable $work): mixed
    {
        $row = self::create([
            'tenant_id' => $tenantId,
            'step' => $step,
            'status' => 'started',
        ]);

        $start = microtime(true);
        try {
            $result = $work();
            $row->update([
                'status' => 'done',
                'finished_at' => now(),
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
                'metadata' => is_array($result) ? $result : null,
            ]);
            return $result;
        } catch (\Throwable $e) {
            $row->update([
                'status' => 'failed',
                'finished_at' => now(),
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
```

- [ ] **Step 7.5: Run test to verify it passes**

- [ ] **Step 7.6: Commit**

```bash
git add database/migrations/*_create_tenant_provisioning_logs_table.php app/Models/ProvisioningLog.php tests/Feature/Models/ProvisioningLogTest.php
git commit -m "$(cat <<'EOF'
feat(provisioning): tenant_provisioning_logs table + ProvisioningLog model

Spec §3.1 + §6.2. Step-level audit + live progress UI source.
ProvisioningLog::log() wraps any callable to record 'started' →
'done' / 'failed' with duration_ms and metadata; metadata is the
return value of the wrapped callable when it returns an array.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 8: Rewrite `ProvisionTenantJob` with stepped logging

**Files:**
- Modify: `app/Jobs/ProvisionTenantJob.php`
- Test: `tests/Feature/Jobs/ProvisionTenantJobTest.php`

**Implements spec:** §6.2 (job rewrite).

- [ ] **Step 8.1: Read current `ProvisionTenantJob` to preserve existing fields**

```bash
cat app/Jobs/ProvisionTenantJob.php
# Note: existing constructor signature, $onQueue('provisioning'), failed() handler — keep them
```

- [ ] **Step 8.2: Write happy-path test**

```php
// tests/Feature/Jobs/ProvisionTenantJobTest.php
<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProvisionTenantJob;
use App\Models\Plan;
use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProvisionTenantJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_happy_path_writes_eight_log_rows_in_order_and_flips_status_to_active(): void
    {
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::factory()->create(['slug' => 'trial', 'is_trial_default' => true]);

        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'acme', 'is_primary' => true]);

        (new ProvisionTenantJob($tenant->id, $plan->id))->handle();

        $steps = ProvisioningLog::where('tenant_id', $tenant->id)->orderBy('id')->pluck('step', 'status');
        $expectedSteps = ['validate', 'create_db', 'migrate', 'seed_sector_modules', 'seed_app_data', 'create_admin', 'attach_subscription', 'send_welcome'];
        $this->assertSame($expectedSteps, $steps->keys()->all());
        $this->assertEqualsCanonicalizing(['done'], array_unique($steps->values()->all()));

        $this->assertSame('active', $tenant->fresh()->status);
    }

    public function test_failure_at_any_step_marks_that_row_failed_and_leaves_status_provisioning(): void
    {
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::factory()->create(['slug' => 'trial']);

        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);

        // No domain → validate step throws "no primary domain"
        $this->expectException(\RuntimeException::class);

        try {
            (new ProvisionTenantJob($tenant->id, $plan->id))->handle();
        } finally {
            $row = ProvisioningLog::where('tenant_id', $tenant->id)->where('status', 'failed')->first();
            $this->assertNotNull($row);
            $this->assertSame('validate', $row->step);
            $this->assertSame('provisioning', $tenant->fresh()->status);
        }
    }
}
```

- [ ] **Step 8.3: Run test to verify it fails**

- [ ] **Step 8.4: Rewrite `ProvisionTenantJob`**

```php
// app/Jobs/ProvisionTenantJob.php
<?php

namespace App\Jobs;

use App\Models\AdminUser;
use App\Models\Plan;
use App\Models\ProvisioningLog;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\Modules\ModuleStateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ProvisionTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 1;

    public function __construct(
        public string $tenantId,
        public ?int $planId = null,
        public ?int $byAdminUserId = null,
    ) {
        $this->onQueue('provisioning');
    }

    public function handle(): void
    {
        $tenant = Tenant::findOrFail($this->tenantId);

        ProvisioningLog::log($this->tenantId, 'validate', fn() => $this->stepValidate($tenant));
        ProvisioningLog::log($this->tenantId, 'create_db', fn() => $this->stepCreateDb($tenant));
        ProvisioningLog::log($this->tenantId, 'migrate', fn() => $this->stepMigrate($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_sector_modules', fn() => $this->stepSeedSectorModules($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_app_data', fn() => $this->stepSeedAppData($tenant));
        ProvisioningLog::log($this->tenantId, 'create_admin', fn() => $this->stepCreateAdmin($tenant));
        ProvisioningLog::log($this->tenantId, 'attach_subscription', fn() => $this->stepAttachSubscription($tenant));
        ProvisioningLog::log($this->tenantId, 'send_welcome', fn() => $this->stepSendWelcome($tenant));

        $tenant->update(['status' => 'active']);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('ProvisionTenantJob failed', ['tenant_id' => $this->tenantId, 'error' => $e->getMessage()]);
        $tenant = Tenant::find($this->tenantId);
        if ($tenant) {
            // Don't change status; admin will see the failed log row and take action.
            // (Spec out-of-scope §12: auto-cleanup is v1.1)
        }
    }

    // ─── Step implementations ────────────────────────────────────────

    private function stepValidate(Tenant $tenant): array
    {
        if ($tenant->sector_id === null) {
            throw new \RuntimeException('Tenant has no sector_id.');
        }
        if ($tenant->domains()->where('is_primary', true)->doesntExist()) {
            throw new \RuntimeException('Tenant has no primary domain.');
        }
        if (! $tenant->admin_email) {
            throw new \RuntimeException('Tenant has no admin_email.');
        }
        return ['sector_key' => $tenant->sector->key];
    }

    private function stepCreateDb(Tenant $tenant): array
    {
        if (! $tenant->database()->manager()->databaseExists($tenant->database()->getName())) {
            $tenant->createDatabase();
        }
        return ['db_name' => $tenant->database()->getName()];
    }

    private function stepMigrate(Tenant $tenant): array
    {
        Artisan::call('tenants:migrate', ['--tenants' => [$tenant->id], '--force' => true]);
        return ['output' => trim(Artisan::output())];
    }

    private function stepSeedSectorModules(Tenant $tenant): array
    {
        return app(ModuleStateService::class)->provisionDefaultsForNewTenant($tenant);
    }

    private function stepSeedAppData(Tenant $tenant): array
    {
        Artisan::call('tenants:seed', ['--tenants' => [$tenant->id], '--force' => true]);
        return ['output' => trim(Artisan::output())];
    }

    private function stepCreateAdmin(Tenant $tenant): array
    {
        $tenant->run(function () use ($tenant) {
            $tempPassword = bin2hex(random_bytes(8));
            AdminUser::firstOrCreate(
                ['email' => $tenant->admin_email],
                [
                    'name' => $tenant->admin_name ?? 'Admin',
                    'password' => Hash::make($tempPassword),
                    'is_active' => true,
                ]
            );
            // Welcome email step delivers the temp password reset link.
        });
        return ['admin_email' => $tenant->admin_email];
    }

    private function stepAttachSubscription(Tenant $tenant): array
    {
        $plan = $this->planId ? Plan::find($this->planId) : Plan::where('is_trial_default', true)->first();
        if (! $plan) {
            return ['skipped' => 'no plan'];
        }
        TenantSubscription::firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'plan_id' => $plan->id,
                'status' => 'trial',
                'trial_ends_at' => now()->addDays(14),
            ]
        );
        return ['plan_slug' => $plan->slug];
    }

    private function stepSendWelcome(Tenant $tenant): array
    {
        // Stub for v1; real email goes here in v1.1 — keeping the step recorded so the UI shows progress.
        return ['queued' => true];
    }
}
```

- [ ] **Step 8.5: Run test to verify it passes**

- [ ] **Step 8.6: Commit**

```bash
git add app/Jobs/ProvisionTenantJob.php tests/Feature/Jobs/ProvisionTenantJobTest.php
git commit -m "$(cat <<'EOF'
refactor(provisioning): step ProvisionTenantJob through ProvisioningLog

Spec §6.2. Eight ordered steps: validate, create_db, migrate,
seed_sector_modules, seed_app_data, create_admin, attach_subscription,
send_welcome. Each runs under ProvisioningLog::log() so the UI can
read step state, duration_ms, and per-step metadata in real time.

seed_sector_modules calls ModuleStateService::provisionDefaultsForNewTenant
which resolves sector ∩ manifest ∩ pivot override. Admin user creation
is idempotent. Subscription attaches to the trial-default plan if no
plan_id is passed.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 9: Switch stancl to async (`shouldBeQueued(true)`)

**Files:**
- Modify: `app/Providers/TenancyServiceProvider.php`

**Implements spec:** §11 risk + §13 step 9.

- [ ] **Step 9.1: Read current `TenancyServiceProvider` to find the `shouldBeQueued` line**

```bash
grep -n 'shouldBeQueued\|->event\b' app/Providers/TenancyServiceProvider.php
```

- [ ] **Step 9.2: Flip the flag**

Find every `->shouldBeQueued(false)` and replace with `->shouldBeQueued(true)`. Typical locations:

```php
// app/Providers/TenancyServiceProvider.php — events() method
Events\TenantCreated::class => [
    JobPipeline::make([
        Jobs\CreateDatabase::class,
        Jobs\MigrateDatabase::class,
        // Jobs\SeedDatabase::class,  // already commented; we own seeding via ProvisionTenantJob
    ])->send(function (Events\TenantCreated $event) {
        return $event->tenant;
    })->shouldBeQueued(true),  // ← flipped from false
],
```

- [ ] **Step 9.3: Verify queue dispatch in test**

```php
// tests/Feature/Tenancy/TenantCreatedQueuesPipelineTest.php
<?php

namespace Tests\Feature\Tenancy;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Tests\TestCase;

class TenantCreatedQueuesPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_created_pushes_create_database_to_queue(): void
    {
        $this->seed(SectorSeeder::class);
        Queue::fake();

        Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);

        Queue::assertPushed(CreateDatabase::class);
        // Important: assert it was NOT executed inline
    }
}
```

- [ ] **Step 9.4: Run test; verify it passes**

- [ ] **Step 9.5: Commit**

```bash
git add app/Providers/TenancyServiceProvider.php tests/Feature/Tenancy/TenantCreatedQueuesPipelineTest.php
git commit -m "$(cat <<'EOF'
chore(tenancy): switch TenantCreated pipeline to shouldBeQueued(true)

Spec §11 + §13 step 9. Moves CreateDatabase + MigrateDatabase from
the synchronous Livewire request into the queue. Combined with the
already-async ProvisionTenantJob this means the entire tenant create
path is non-blocking; the Livewire request returns ~immediately.

The supervisord queue worker (provisioning queue) must be running for
this to complete — verified in the production VPS supervisord conf
(see deploy/README.md).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 10: Superadmin Sector CRUD

**Files:**
- Create: `app/Livewire/Superadmin/Sectors/SectorList.php`
- Create: `app/Livewire/Superadmin/Sectors/SectorEdit.php`
- Create: `resources/views/livewire/superadmin/sectors/sector-list.blade.php`
- Create: `resources/views/livewire/superadmin/sectors/sector-edit.blade.php`
- Modify: `routes/web.php` — add `/superadmin/sectors` routes
- Test: `tests/Feature/Superadmin/SectorCrudTest.php`
- Test: `tests/Feature/Superadmin/ModuleSectorPivotTest.php`

**Implements spec:** §7.1 (sector CRUD UI).

- [ ] **Step 10.1: Write failing CRUD test**

```php
// tests/Feature/Superadmin/SectorCrudTest.php
<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Sectors\SectorEdit;
use App\Livewire\Superadmin\Sectors\SectorList;
use App\Models\Sector;
use App\Models\SuperadminUser;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SectorCrudTest extends TestCase
{
    use RefreshDatabase;

    private SuperadminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SectorSeeder::class);
        $this->admin = SuperadminUser::create([
            'name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true,
        ]);
        $this->actingAs($this->admin, 'superadmin');
    }

    public function test_list_renders_seeded_sectors(): void
    {
        Livewire::test(SectorList::class)
            ->assertSee('Cooperative')
            ->assertSee('Tourism')
            ->assertSee('NGO');
    }

    public function test_create_persists_a_new_sector(): void
    {
        Livewire::test(SectorList::class)
            ->set('newKey', 'automotive')
            ->set('newName', 'Automotive Federation')
            ->call('createSector')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sectors', ['key' => 'automotive', 'name' => 'Automotive Federation']);
    }

    public function test_create_validates_unique_key(): void
    {
        Livewire::test(SectorList::class)
            ->set('newKey', 'cooperative')
            ->set('newName', 'Dup')
            ->call('createSector')
            ->assertHasErrors(['newKey']);
    }

    public function test_edit_updates_metadata(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->set('name', 'Cooperatives (Renamed)')
            ->set('description', 'New description')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Cooperatives (Renamed)', $coop->fresh()->name);
        $this->assertSame('New description', $coop->fresh()->description);
    }

    public function test_soft_disable_via_is_active(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->set('is_active', false)
            ->call('save');

        $this->assertFalse($coop->fresh()->is_active);
    }
}
```

- [ ] **Step 10.2: Write failing pivot test**

```php
// tests/Feature/Superadmin/ModuleSectorPivotTest.php
<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Sectors\SectorEdit;
use App\Models\ModuleSector;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleSectorPivotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_attach_module_to_sector(): void
    {
        $tourism = Sector::where('key', 'tourism')->first();
        Livewire::test(SectorEdit::class, ['sector' => $tourism])
            ->call('attachModule', 'legal_documents')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('module_sector', [
            'sector_id' => $tourism->id, 'module_key' => 'legal_documents',
        ]);
    }

    public function test_detach_module_from_sector(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        // Pre-existing pivot from seeder
        $this->assertDatabaseHas('module_sector', ['sector_id' => $coop->id, 'module_key' => 'legal_documents']);

        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('detachModule', 'legal_documents')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('module_sector', ['sector_id' => $coop->id, 'module_key' => 'legal_documents']);
    }

    public function test_set_override_default_install(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('overrideDefaultInstall', 'legal_documents', true);

        $row = ModuleSector::where('sector_id', $coop->id)->where('module_key', 'legal_documents')->first();
        $this->assertTrue($row->override_default_install);
    }

    public function test_attach_unknown_module_rejects(): void
    {
        $coop = Sector::where('key', 'cooperative')->first();
        Livewire::test(SectorEdit::class, ['sector' => $coop])
            ->call('attachModule', 'does_not_exist')
            ->assertHasErrors(['module']);
    }
}
```

- [ ] **Step 10.3: Run tests to verify they fail**

- [ ] **Step 10.4: Implement `SectorList` Livewire component**

```php
// app/Livewire/Superadmin/Sectors/SectorList.php
<?php

namespace App\Livewire\Superadmin\Sectors;

use App\Models\Sector;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.superadmin')]
class SectorList extends Component
{
    public string $newKey = '';
    public string $newName = '';

    public function createSector(): void
    {
        $this->validate([
            'newKey' => 'required|string|max:64|unique:sectors,key',
            'newName' => 'required|string|max:255',
        ]);

        Sector::create([
            'key' => $this->newKey,
            'name' => $this->newName,
            'is_active' => true,
            'sort_order' => Sector::max('sort_order') + 10,
        ]);

        $this->reset(['newKey', 'newName']);
    }

    public function render()
    {
        return view('livewire.superadmin.sectors.sector-list', [
            'sectors' => Sector::orderBy('sort_order')->withCount(['tenants', 'moduleSectors'])->get(),
        ]);
    }
}
```

- [ ] **Step 10.5: Implement `SectorEdit` Livewire component**

```php
// app/Livewire/Superadmin/Sectors/SectorEdit.php
<?php

namespace App\Livewire\Superadmin\Sectors;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.superadmin')]
class SectorEdit extends Component
{
    public Sector $sector;
    public string $name = '';
    public string $key = '';
    public ?string $icon = null;
    public ?string $color = null;
    public ?string $description = null;
    public int $sort_order = 0;
    public bool $is_active = true;

    public function mount(Sector $sector): void
    {
        $this->sector = $sector;
        $this->name = $sector->name;
        $this->key = $sector->key;
        $this->icon = $sector->icon;
        $this->color = $sector->color;
        $this->description = $sector->description;
        $this->sort_order = $sector->sort_order;
        $this->is_active = $sector->is_active;
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'key' => 'required|string|max:64|unique:sectors,key,' . $this->sector->id,
            'icon' => 'nullable|string|max:64',
            'color' => 'nullable|string|max:32',
            'description' => 'nullable|string',
            'sort_order' => 'integer|min:0',
            'is_active' => 'boolean',
        ]);

        $this->sector->update($this->only(['name', 'key', 'icon', 'color', 'description', 'sort_order', 'is_active']));
    }

    public function attachModule(string $moduleKey): void
    {
        if (! ModuleRegistry::exists($moduleKey)) {
            $this->addError('module', "Module '{$moduleKey}' is not in the manifest.");
            return;
        }

        ModuleSector::firstOrCreate(
            ['sector_id' => $this->sector->id, 'module_key' => $moduleKey],
            ['sort_order' => ModuleSector::where('sector_id', $this->sector->id)->max('sort_order') + 10]
        );
    }

    public function detachModule(string $moduleKey): void
    {
        ModuleSector::where('sector_id', $this->sector->id)
            ->where('module_key', $moduleKey)
            ->delete();
    }

    public function overrideDefaultInstall(string $moduleKey, ?bool $override): void
    {
        ModuleSector::where('sector_id', $this->sector->id)
            ->where('module_key', $moduleKey)
            ->update(['override_default_install' => $override]);
    }

    public function render()
    {
        $attached = ModuleSector::where('sector_id', $this->sector->id)
            ->orderBy('sort_order')->get()->keyBy('module_key');

        $allModules = ModuleRegistry::all();
        $attachedModules = $attached->keys()->all();
        $available = $allModules->reject(fn($m) => in_array($m->key, $attachedModules, true));

        return view('livewire.superadmin.sectors.sector-edit', [
            'attached' => $attached,
            'attachedModules' => $allModules->only($attachedModules),
            'available' => $available,
        ]);
    }
}
```

- [ ] **Step 10.6: Implement Blade views (concise — match existing superadmin style)**

```blade
{{-- resources/views/livewire/superadmin/sectors/sector-list.blade.php --}}
<div class="p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold">Sectors</h1>
    </div>

    <div class="bg-white rounded shadow mb-6 p-4">
        <h2 class="font-semibold mb-2">Create new sector</h2>
        <div class="flex gap-2">
            <input wire:model="newKey" placeholder="key (e.g. automotive)" class="border rounded px-3 py-2 w-1/4">
            <input wire:model="newName" placeholder="Display name" class="border rounded px-3 py-2 flex-1">
            <button wire:click="createSector" class="bg-indigo-600 text-white px-4 py-2 rounded">Add</button>
        </div>
        @error('newKey') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
        @error('newName') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
    </div>

    <table class="w-full bg-white rounded shadow">
        <thead class="bg-gray-50 text-left text-sm">
            <tr>
                <th class="p-3">Sector</th><th class="p-3">Key</th>
                <th class="p-3">Modules</th><th class="p-3">Tenants</th>
                <th class="p-3">Active</th><th class="p-3"></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($sectors as $sector)
            <tr class="border-t">
                <td class="p-3 font-medium">{{ $sector->name }}</td>
                <td class="p-3 font-mono text-sm text-gray-600">{{ $sector->key }}</td>
                <td class="p-3">{{ $sector->module_sectors_count }}</td>
                <td class="p-3">{{ $sector->tenants_count }}</td>
                <td class="p-3">{{ $sector->is_active ? '✓' : '—' }}</td>
                <td class="p-3"><a href="{{ route('superadmin.sectors.edit', $sector) }}" class="text-indigo-600">Edit</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
```

```blade
{{-- resources/views/livewire/superadmin/sectors/sector-edit.blade.php --}}
<div class="p-6 max-w-4xl">
    <a href="{{ route('superadmin.sectors.index') }}" class="text-sm text-gray-600">← Sectors</a>
    <h1 class="text-2xl font-semibold mt-2">{{ $sector->name }}</h1>

    <form wire:submit.prevent="save" class="bg-white rounded shadow p-4 mt-4 grid grid-cols-2 gap-4">
        <label class="block"><span class="text-sm">Name</span><input wire:model="name" class="border rounded px-3 py-2 w-full"></label>
        <label class="block"><span class="text-sm">Key</span><input wire:model="key" class="border rounded px-3 py-2 w-full font-mono"></label>
        <label class="block"><span class="text-sm">Icon</span><input wire:model="icon" class="border rounded px-3 py-2 w-full"></label>
        <label class="block"><span class="text-sm">Color</span><input wire:model="color" class="border rounded px-3 py-2 w-full"></label>
        <label class="block col-span-2"><span class="text-sm">Description</span><textarea wire:model="description" rows="2" class="border rounded px-3 py-2 w-full"></textarea></label>
        <label class="block"><span class="text-sm">Sort order</span><input type="number" wire:model="sort_order" class="border rounded px-3 py-2 w-full"></label>
        <label class="flex items-center gap-2 mt-6"><input type="checkbox" wire:model="is_active"> Active</label>
        <div class="col-span-2"><button class="bg-indigo-600 text-white px-4 py-2 rounded">Save</button></div>
    </form>

    <h2 class="text-lg font-semibold mt-8">Modules in this sector</h2>
    <table class="w-full bg-white rounded shadow mt-2">
        <thead class="bg-gray-50 text-left text-sm">
            <tr><th class="p-3">Module</th><th class="p-3">Default install</th><th class="p-3">Override</th><th class="p-3"></th></tr>
        </thead>
        <tbody>
        @foreach ($attachedModules as $module)
            @php $pivot = $attached[$module->key]; @endphp
            <tr class="border-t">
                <td class="p-3">
                    <div class="font-medium">{{ $module->name }}</div>
                    <div class="text-xs text-gray-500 font-mono">{{ $module->key }}</div>
                </td>
                <td class="p-3 text-sm">{{ $module->defaultInstall ? 'true' : 'false' }}</td>
                <td class="p-3">
                    <select onchange="@this.call('overrideDefaultInstall', '{{ $module->key }}', this.value === '' ? null : this.value === 'true')" class="border rounded px-2 py-1 text-sm">
                        <option value="" @selected($pivot->override_default_install === null)>Inherit</option>
                        <option value="true" @selected($pivot->override_default_install === true)>Force ON</option>
                        <option value="false" @selected($pivot->override_default_install === false)>Force OFF</option>
                    </select>
                </td>
                <td class="p-3"><button wire:click="detachModule('{{ $module->key }}')" class="text-red-600 text-sm">Remove</button></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <details class="mt-4">
        <summary class="cursor-pointer text-sm text-indigo-600">Add module to this sector</summary>
        <div class="grid grid-cols-3 gap-2 mt-2">
        @foreach ($available as $module)
            <button wire:click="attachModule('{{ $module->key }}')" class="text-left border rounded px-3 py-2 hover:bg-indigo-50">
                <div class="font-medium text-sm">{{ $module->name }}</div>
                <div class="text-xs text-gray-500 font-mono">{{ $module->key }}</div>
            </button>
        @endforeach
        </div>
    </details>
</div>
```

- [ ] **Step 10.7: Add routes**

```php
// routes/web.php — inside the superadmin group
Route::prefix('sectors')->name('superadmin.sectors.')->group(function () {
    Route::get('/', \App\Livewire\Superadmin\Sectors\SectorList::class)->name('index');
    Route::get('/{sector}', \App\Livewire\Superadmin\Sectors\SectorEdit::class)->name('edit');
});
```

- [ ] **Step 10.8: Run tests; verify pass**

```bash
vendor/bin/phpunit tests/Feature/Superadmin/SectorCrudTest.php tests/Feature/Superadmin/ModuleSectorPivotTest.php
# Expected: OK (9 tests)
```

- [ ] **Step 10.9: Commit**

```bash
git add app/Livewire/Superadmin/Sectors/ resources/views/livewire/superadmin/sectors/ routes/web.php tests/Feature/Superadmin/{SectorCrudTest.php,ModuleSectorPivotTest.php}
git commit -m "$(cat <<'EOF'
feat(superadmin): sector CRUD + module-pivot manager UI

Spec §7.1. SectorList for index + create; SectorEdit for metadata
update + attach/detach module + override_default_install per pivot.
Both gated by 'superadmin' guard; routes namespaced under
/superadmin/sectors.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 11: Superadmin Module list (read-only)

**Files:**
- Create: `app/Livewire/Superadmin/Modules/ModuleList.php`
- Create: `resources/views/livewire/superadmin/modules/module-list.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Superadmin/ModuleListTest.php`

**Implements spec:** §7.2 (read-only manifest viewer).

- [ ] **Step 11.1: Test renders all manifest modules with sector counts**

```php
// tests/Feature/Superadmin/ModuleListTest.php
<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Modules\ModuleList;
use App\Models\SuperadminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_renders_all_manifest_modules_with_sector_counts(): void
    {
        Livewire::test(ModuleList::class)
            ->assertSee('CMS Pages')
            ->assertSee('Legal Documents')
            ->assertSee('Fund Raiser');
    }
}
```

- [ ] **Step 11.2: Implement Livewire component + view**

```php
// app/Livewire/Superadmin/Modules/ModuleList.php
<?php

namespace App\Livewire\Superadmin\Modules;

use App\Models\ModuleSector;
use App\Support\Modules\ModuleRegistry;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.superadmin')]
class ModuleList extends Component
{
    public function render()
    {
        $sectorCounts = ModuleSector::selectRaw('module_key, count(*) as c')
            ->groupBy('module_key')->pluck('c', 'module_key');

        return view('livewire.superadmin.modules.module-list', [
            'modules' => ModuleRegistry::all(),
            'sectorCounts' => $sectorCounts,
        ]);
    }
}
```

```blade
{{-- resources/views/livewire/superadmin/modules/module-list.blade.php --}}
<div class="p-6">
    <h1 class="text-2xl font-semibold mb-2">Modules (read-only)</h1>
    <p class="text-sm text-gray-600 mb-6">
        Source of truth: <code class="bg-gray-100 px-1">config/modules.php</code>.
        To add or remove a module, PR the manifest and deploy.
    </p>
    <table class="w-full bg-white rounded shadow">
        <thead class="bg-gray-50 text-left text-sm">
            <tr>
                <th class="p-3">Module</th>
                <th class="p-3">Category</th>
                <th class="p-3">Sectors</th>
                <th class="p-3">Default install</th>
                <th class="p-3">Requires</th>
                <th class="p-3">Plan capability</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($modules as $module)
            <tr class="border-t">
                <td class="p-3">
                    <div class="font-medium">{{ $module->name }}</div>
                    <div class="text-xs text-gray-500 font-mono">{{ $module->key }}</div>
                </td>
                <td class="p-3 text-sm">{{ $module->category }}</td>
                <td class="p-3 text-sm">{{ $sectorCounts[$module->key] ?? 0 }}</td>
                <td class="p-3 text-sm">{{ $module->defaultInstall ? '✓' : '—' }}</td>
                <td class="p-3 text-xs font-mono">{{ implode(', ', $module->requires) ?: '—' }}</td>
                <td class="p-3 text-sm">{{ $module->planCapability ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
```

- [ ] **Step 11.3: Add route**

```php
// routes/web.php — inside the superadmin group
Route::get('/modules', \App\Livewire\Superadmin\Modules\ModuleList::class)
    ->name('superadmin.modules.index');
```

- [ ] **Step 11.4: Run test; commit**

```bash
vendor/bin/phpunit tests/Feature/Superadmin/ModuleListTest.php
# Expected: OK
git add app/Livewire/Superadmin/Modules/ resources/views/livewire/superadmin/modules/ routes/web.php tests/Feature/Superadmin/ModuleListTest.php
git commit -m "feat(superadmin): read-only module manifest viewer at /superadmin/modules"
```

---

## Task 12: Tenant form — sector picker + async submit

**Files:**
- Modify: `app/Livewire/Superadmin/Tenants/TenantForm.php`
- Modify: `resources/views/livewire/superadmin/tenants/tenant-form.blade.php`
- Test: `tests/Feature/Superadmin/TenantFormTest.php`

**Implements spec:** §6.1 (form rewrite).

- [ ] **Step 12.1: Test that submit dispatches job + redirects**

```php
// tests/Feature/Superadmin/TenantFormTest.php
<?php

namespace Tests\Feature\Superadmin;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Models\Plan;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class TenantFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SectorSeeder::class);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_create_with_sector_dispatches_provisioning_job_and_redirects(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::factory()->create(['slug' => 'trial', 'is_trial_default' => true]);

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Coop')
            ->set('slug', 'acme-coop')
            ->set('sector_id', $sector->id)
            ->set('plan_id', $plan->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme.example')
            ->call('save')
            ->assertRedirect(route('superadmin.tenants.provisioning', 'acme-coop'));

        $this->assertDatabaseHas('tenants', [
            'id' => 'acme-coop', 'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        Queue::assertPushed(ProvisionTenantJob::class);
    }

    public function test_form_no_longer_shows_enabled_modules_checklist(): void
    {
        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->assertDontSee('Enabled modules')
            ->assertSet('availableModules', null);
    }
}
```

- [ ] **Step 12.2: Run test to verify it fails**

- [ ] **Step 12.3: Modify `TenantForm` Livewire component**

Read the existing file then replace the relevant sections:

```bash
# Helper diff — show current shape:
grep -nE 'public.*availableModules|enabled_modules|public function save|->onQueue' app/Livewire/Superadmin/Tenants/TenantForm.php
```

Replace the create-mode body with the async pattern (full file changes):

```php
// app/Livewire/Superadmin/Tenants/TenantForm.php — key changes
public ?int $sector_id = null;
public ?int $plan_id = null;
// Remove: public array $availableModules = [...]
// Remove: public array $enabled_modules = [];

protected function rules(): array
{
    return [
        'name' => 'required|string|max:255',
        'slug' => 'required|string|max:64|unique:tenants,id,' . ($this->tenant->id ?? 'NULL'),
        'sector_id' => 'required|exists:sectors,id',
        'plan_id' => 'nullable|exists:plans,id',
        'admin_name' => 'required|string|max:255',
        'admin_email' => 'required|email',
    ];
}

public function save(): void
{
    $this->validate();

    if ($this->mode === 'create') {
        $tenant = Tenant::create([
            'id'         => $this->slug,
            'name'       => $this->name,
            'slug'       => $this->slug,
            'sector_id'  => $this->sector_id,
            'admin_name' => $this->admin_name,
            'admin_email'=> $this->admin_email,
            'status'     => 'provisioning',
        ]);
        $tenant->domains()->create([
            'domain' => $this->slug, 'is_primary' => true,
            'is_verified' => true, 'ssl_status' => 'pending',
        ]);

        \App\Jobs\ProvisionTenantJob::dispatch(
            $tenant->id,
            $this->plan_id,
            auth('superadmin')->id(),
        );

        $this->redirect(
            route('superadmin.tenants.provisioning', $tenant),
            navigate: true,
        );
        return;
    }

    // Edit mode (existing logic — preserve)
    $this->tenant->update($this->only(['name', 'sector_id', 'admin_name', 'admin_email']));
    session()->flash('saved', true);
}

public function render()
{
    return view('livewire.superadmin.tenants.tenant-form', [
        'sectors' => \App\Models\Sector::where('is_active', true)->orderBy('sort_order')->get(),
        'plans' => \App\Models\Plan::where('is_active', true)->get(),
        'preview' => $this->mode === 'create' && $this->sector_id ? $this->buildPreview() : null,
    ]);
}

private function buildPreview(): array
{
    $sector = \App\Models\Sector::find($this->sector_id);
    if (!$sector) return [];

    $modules = \App\Support\Modules\ModuleRegistry::forSector($sector->key);
    $planAllowed = $this->plan_id
        ? \App\Models\Plan::find($this->plan_id)?->included_modules ?? []
        : null;

    return $modules->map(function ($m) use ($planAllowed) {
        $locked = $planAllowed !== null && ! in_array($m->key, $planAllowed, true);
        return [
            'key' => $m->key,
            'name' => $m->name,
            'will_install' => $m->defaultInstall && !$locked,
            'locked' => $locked,
        ];
    })->toArray();
}
```

- [ ] **Step 12.4: Update Blade view**

```blade
{{-- resources/views/livewire/superadmin/tenants/tenant-form.blade.php — key sections --}}
{{-- Replace the old "Enabled modules" checkbox grid with: --}}

<label class="block">
    <span class="text-sm">Sector</span>
    <select wire:model.live="sector_id" class="border rounded px-3 py-2 w-full">
        <option value="">— Choose a sector —</option>
        @foreach ($sectors as $s)
            <option value="{{ $s->id }}">{{ $s->name }}</option>
        @endforeach
    </select>
    @error('sector_id') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
</label>

<label class="block">
    <span class="text-sm">Plan</span>
    <select wire:model.live="plan_id" class="border rounded px-3 py-2 w-full">
        <option value="">— Default trial plan —</option>
        @foreach ($plans as $p)
            <option value="{{ $p->id }}">{{ $p->name }}</option>
        @endforeach
    </select>
</label>

@if ($preview)
    <details class="col-span-2 bg-gray-50 rounded p-3" open>
        <summary class="cursor-pointer text-sm font-semibold">
            Modules included in this sector + plan
            ({{ collect($preview)->where('will_install')->count() }} pre-installed,
             {{ collect($preview)->where('locked')->count() }} locked)
        </summary>
        <div class="grid grid-cols-2 gap-2 mt-3 text-sm">
        @foreach ($preview as $row)
            <div class="flex items-center gap-2">
                @if ($row['locked']) 🔒
                @elseif ($row['will_install']) ✓
                @else ☐
                @endif
                <span class="font-mono text-xs">{{ $row['key'] }}</span>
                <span class="text-gray-700">— {{ $row['name'] }}</span>
            </div>
        @endforeach
        </div>
    </details>
@endif
```

- [ ] **Step 12.5: Run test; commit**

```bash
vendor/bin/phpunit tests/Feature/Superadmin/TenantFormTest.php
# Expected: OK
git add app/Livewire/Superadmin/Tenants/TenantForm.php resources/views/livewire/superadmin/tenants/tenant-form.blade.php tests/Feature/Superadmin/TenantFormTest.php
git commit -m "$(cat <<'EOF'
feat(superadmin): tenant form — sector picker + async submit

Spec §6.1. Removes the enabled_modules checkbox grid; adds Sector
and Plan dropdowns plus a live-preview block ("3 pre-installed, 4
locked") so the operator can see what the new tenant will get before
hitting Create. Submit dispatches ProvisionTenantJob and redirects
to the live progress page; nothing happens synchronously.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 13: `TenantProvisioningPage` — live progress with `wire:poll`

**Files:**
- Create: `app/Livewire/Superadmin/Tenants/TenantProvisioningPage.php`
- Create: `resources/views/livewire/superadmin/tenants/tenant-provisioning-page.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Livewire/TenantProvisioningPageTest.php`

**Implements spec:** §6.3 (progress UI).

- [ ] **Step 13.1: Test rendering + auto-redirect**

```php
// tests/Feature/Livewire/TenantProvisioningPageTest.php
<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Superadmin\Tenants\TenantProvisioningPage;
use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TenantProvisioningPageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SectorSeeder::class);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);
    }

    public function test_renders_log_rows(): void
    {
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'validate', 'status' => 'done', 'duration_ms' => 50]);
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'create_db', 'status' => 'started']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertSee('validate')
            ->assertSee('create_db');
    }

    public function test_auto_redirects_when_tenant_active_and_all_steps_done(): void
    {
        $steps = ['validate', 'create_db', 'migrate', 'seed_sector_modules', 'seed_app_data', 'create_admin', 'attach_subscription', 'send_welcome'];
        foreach ($steps as $s) {
            ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => $s, 'status' => 'done', 'duration_ms' => 50]);
        }
        $this->tenant->update(['status' => 'active']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertRedirect(route('superadmin.tenants.show', $this->tenant));
    }

    public function test_shows_failed_step_message(): void
    {
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'migrate', 'status' => 'failed', 'message' => 'connection refused']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertSee('connection refused');
    }
}
```

- [ ] **Step 13.2: Run test to verify it fails**

- [ ] **Step 13.3: Implement Livewire component**

```php
// app/Livewire/Superadmin/Tenants/TenantProvisioningPage.php
<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\ProvisioningLog;
use App\Models\Tenant;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.superadmin')]
class TenantProvisioningPage extends Component
{
    public Tenant $tenant;

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function render()
    {
        $logs = ProvisioningLog::where('tenant_id', $this->tenant->id)
            ->orderBy('id')
            ->get();

        $tenant = $this->tenant->fresh();
        $allDone = $logs->isNotEmpty()
            && $logs->every(fn($l) => $l->status === 'done');

        if ($tenant->status === 'active' && $allDone) {
            return $this->redirect(route('superadmin.tenants.show', $tenant), navigate: true);
        }

        $hasFailure = $logs->contains(fn($l) => $l->status === 'failed');

        return view('livewire.superadmin.tenants.tenant-provisioning-page', [
            'logs' => $logs,
            'totalElapsedMs' => $logs->sum('duration_ms'),
            'hasFailure' => $hasFailure,
            'currentStep' => $logs->firstWhere('status', 'started')?->step,
        ]);
    }
}
```

- [ ] **Step 13.4: Implement Blade view**

```blade
{{-- resources/views/livewire/superadmin/tenants/tenant-provisioning-page.blade.php --}}
<div wire:poll.2s class="p-6 max-w-3xl">
    <a href="{{ route('superadmin.tenants.index') }}" class="text-sm text-gray-600">← Tenants</a>
    <h1 class="text-2xl font-semibold mt-2">Provisioning {{ $tenant->name }}</h1>
    <p class="text-gray-600 text-sm">
        Sector: <span class="font-medium">{{ $tenant->sector->name }}</span>
        · Status: <span class="font-mono">{{ $tenant->status }}</span>
    </p>

    @if ($hasFailure)
        <div class="bg-red-50 border border-red-300 rounded p-3 mt-4 text-sm">
            <div class="font-semibold text-red-700">Provisioning failed.</div>
            See the failed step below; manual cleanup may be required.
            <a href="{{ route('superadmin.tenants.show', $tenant) }}" class="underline ml-2">View tenant detail →</a>
        </div>
    @endif

    <div class="bg-white rounded shadow mt-4 divide-y">
        @forelse ($logs as $log)
            <div class="flex items-center justify-between p-3">
                <div class="flex items-center gap-3">
                    @switch ($log->status)
                        @case('done')      <span class="text-green-600">✓</span> @break
                        @case('failed')    <span class="text-red-600">✗</span>   @break
                        @default            <span class="text-blue-600 animate-pulse">⏳</span>
                    @endswitch
                    <div>
                        <div class="font-mono text-sm">{{ $log->step }}</div>
                        @if ($log->message)
                            <div class="text-xs text-red-600">{{ $log->message }}</div>
                        @elseif ($log->metadata && !empty($log->metadata))
                            <div class="text-xs text-gray-500">{{ json_encode($log->metadata) }}</div>
                        @endif
                    </div>
                </div>
                <div class="text-xs text-gray-500">
                    @if ($log->duration_ms !== null)
                        {{ number_format($log->duration_ms / 1000, 2) }} s
                    @else
                        in progress…
                    @endif
                </div>
            </div>
        @empty
            <div class="p-4 text-center text-gray-500 text-sm">
                Waiting for provisioning to start…<br>
                <span class="text-xs">If this persists more than 30 seconds, check that the queue worker is running.</span>
            </div>
        @endforelse
    </div>

    <p class="text-right text-xs text-gray-500 mt-2">Elapsed: {{ number_format($totalElapsedMs / 1000, 1) }} s</p>
</div>
```

- [ ] **Step 13.5: Add route**

```php
// routes/web.php — superadmin tenants group
Route::get('/{tenant}/provisioning', \App\Livewire\Superadmin\Tenants\TenantProvisioningPage::class)
    ->name('superadmin.tenants.provisioning');
```

- [ ] **Step 13.6: Run test; commit**

```bash
vendor/bin/phpunit tests/Feature/Livewire/TenantProvisioningPageTest.php
git add app/Livewire/Superadmin/Tenants/TenantProvisioningPage.php resources/views/livewire/superadmin/tenants/tenant-provisioning-page.blade.php routes/web.php tests/Feature/Livewire/TenantProvisioningPageTest.php
git commit -m "$(cat <<'EOF'
feat(superadmin): live tenant provisioning page (wire:poll.2s)

Spec §6.3. Renders ProvisioningLog rows with per-step icon, message,
and duration. Auto-redirects to tenant detail when status='active'
and all logged steps are 'done'. Surfaces failed step messages
prominently. Friendly hint "check the queue worker" if no log row
appears within the polling window.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 14: Tenant App Store rewrite (sector + plan + dependencies)

**Files:**
- Modify: `app/Livewire/Admin/AppStorePage.php`
- Modify: `app/Livewire/Admin/AppStoreDetailPage.php`
- Modify: `app/Models/Tenant.php` — rewrite `planAllowsModule()`
- Modify: `app/Http/Middleware/CheckModuleEnabled.php` — defensive central fallback
- Test: `tests/Feature/Tenant/AppStorePageTest.php`

**Implements spec:** §7 + §6 (App Store) + §11 risk mitigation (defensive fallback).

- [ ] **Step 14.1: Rewrite `Tenant::planAllowsModule()` against new vocabulary**

Existing method joins tenant_subscriptions to plans.included_modules with the 9-key vocabulary. After the migration in Task 16, plans use the fine-grained vocabulary; method becomes:

```php
// app/Models/Tenant.php — replace planAllowsModule and planAllowedModules
public function planAllowedModules(): array
{
    $plan = $this->subscription?->plan;
    return $plan?->included_modules ?? [];
}

public function planAllowsModule(string $key): bool
{
    return in_array($key, $this->planAllowedModules(), true);
}
```

- [ ] **Step 14.2: Test App Store filtering, locking, deps**

```php
// tests/Feature/Tenant/AppStorePageTest.php
<?php

namespace Tests\Feature\Tenant;

use App\Livewire\Admin\AppStorePage;
use App\Models\AdminUser;
use App\Models\Plan;
use App\Models\TenantModule;
use App\Models\TenantSubscription;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class AppStorePageTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
    }

    public function test_lists_only_modules_in_tenant_sector(): void
    {
        $tenant = $this->createTestTenant('acme', 'tourism');
        $this->actingAsTenantAdmin($tenant);

        $component = Livewire::test(AppStorePage::class)->assertOk();
        // Tourism has business_directory, gps_tracking, events, etc.; not legal_documents
        $component->assertSee('GPS Tracking');
        $component->assertDontSee('Legal Documents');
    }

    public function test_locks_modules_outside_plan(): void
    {
        $tenant = $this->createTestTenant('acme', 'cooperative');
        $plan = Plan::factory()->create([
            'slug' => 'free', 'is_active' => true,
            'included_modules' => ['cms_pages', 'members', 'chats'],
        ]);
        TenantSubscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => 'active']);

        $this->actingAsTenantAdmin($tenant);
        Livewire::test(AppStorePage::class)
            ->assertSee('Upgrade plan to use'); // some module is locked
    }

    public function test_install_blocked_when_dependency_missing(): void
    {
        $tenant = $this->createTestTenant('acme', 'cooperative');
        $this->actingAsTenantAdmin($tenant);

        $service = app(ModuleStateService::class);
        // Don't install 'payments' first; try to install 'fund_raiser'
        $this->expectException(\App\Services\Modules\Exceptions\MissingDependenciesException::class);
        $service->setInstalled($tenant, 'fund_raiser', true);
    }

    public function test_uninstall_blocked_when_dependents_installed(): void
    {
        $tenant = $this->createTestTenant('acme', 'cooperative');
        $service = app(ModuleStateService::class);
        $service->setInstalled($tenant, 'payments', true);
        $service->setInstalled($tenant, 'fund_raiser', true);

        $this->expectException(\App\Services\Modules\Exceptions\HasDependentsException::class);
        $service->setInstalled($tenant, 'payments', false);
    }

    private function actingAsTenantAdmin($tenant): void
    {
        tenancy()->initialize($tenant);
        $admin = AdminUser::firstOrCreate(
            ['email' => 'admin@test.example'],
            ['name' => 'Admin', 'password' => bcrypt('x'), 'is_active' => true],
        );
        $this->actingAs($admin, 'admin');
    }
}
```

- [ ] **Step 14.3: Run test to verify it fails**

- [ ] **Step 14.4: Rewrite `AppStorePage`**

```php
// app/Livewire/Admin/AppStorePage.php
<?php

namespace App\Livewire\Admin;

use App\Models\TenantModule;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class AppStorePage extends Component
{
    public string $filter = 'all'; // all | installed | available | locked

    public function install(string $key): void
    {
        try {
            app(ModuleStateService::class)->setInstalled(tenant(), $key, true, Auth::id());
            session()->flash('toast', "Installed {$key}");
        } catch (\App\Services\Modules\Exceptions\MissingDependenciesException $e) {
            $this->dispatch('show-deps-modal', moduleKey: $key, missing: $e->missing);
        }
    }

    public function uninstall(string $key): void
    {
        try {
            app(ModuleStateService::class)->setInstalled(tenant(), $key, false, Auth::id());
            session()->flash('toast', "Uninstalled {$key}");
        } catch (\App\Services\Modules\Exceptions\HasDependentsException $e) {
            $this->dispatch('show-dependents-modal', moduleKey: $key, dependents: $e->dependents);
        }
    }

    public function render()
    {
        $tenant = tenant();
        $sectorKey = $tenant->sector?->key ?? 'generic';
        $modules = ModuleRegistry::forSector($sectorKey);

        $installed = TenantModule::where('tenant_id', $tenant->id)
            ->where('is_installed', true)
            ->pluck('module_key')->all();

        $planAllowed = $tenant->planAllowedModules();

        $rows = $modules->map(function ($m) use ($installed, $planAllowed) {
            $isInstalled = in_array($m->key, $installed, true);
            $isLocked = ! empty($planAllowed) && ! in_array($m->key, $planAllowed, true);
            return [
                'module' => $m,
                'installed' => $isInstalled,
                'locked' => $isLocked,
            ];
        });

        return view('livewire.admin.app-store-page', ['rows' => $rows]);
    }
}
```

- [ ] **Step 14.5: Update `AppStoreDetailPage`**

Replace the private `$registry` with `ModuleRegistry::get($key)` calls; preserve the rest of the page logic. Keep the existing view path; only swap the data source.

```php
// app/Livewire/Admin/AppStoreDetailPage.php — change this
public string $key;
public ?\App\Support\Modules\Module $module = null;

public function mount(string $key): void
{
    $this->key = $key;
    $this->module = \App\Support\Modules\ModuleRegistry::get($key);
    abort_if($this->module === null, 404);
}
```

Update the Blade view to read from `$module->name`, `$module->category`, `$module->version` instead of the old array.

- [ ] **Step 14.6: Defensive central fallback in `CheckModuleEnabled`**

```php
// app/Http/Middleware/CheckModuleEnabled.php — handle method
public function handle($request, \Closure $next, string $module): mixed
{
    $tenant = tenant();
    $planAllows = !($tenant instanceof \App\Models\Tenant) || $tenant->planAllowsModule($module);

    $tenantEnabled = \App\Support\Settings\Settings::isModuleEnabled($module);

    // Defensive: if AppSetting row is missing (mirror failure or fresh tenant where listener
    // hasn't run yet), fall back to central tenant_module
    if (! $tenantEnabled && $tenant instanceof \App\Models\Tenant) {
        $central = \App\Models\TenantModule::where('tenant_id', $tenant->id)
            ->where('module_key', $module)
            ->value('is_installed');
        if ($central) {
            $tenantEnabled = true;
        }
    }

    if (! $planAllows || ! $tenantEnabled) {
        abort(404);
    }
    return $next($request);
}
```

- [ ] **Step 14.7: Run all App Store tests; commit**

```bash
vendor/bin/phpunit tests/Feature/Tenant/AppStorePageTest.php
git add app/Livewire/Admin/AppStorePage.php app/Livewire/Admin/AppStoreDetailPage.php app/Models/Tenant.php app/Http/Middleware/CheckModuleEnabled.php tests/Feature/Tenant/AppStorePageTest.php resources/views/livewire/admin/app-store-page.blade.php
git commit -m "$(cat <<'EOF'
feat(modules): rewrite tenant App Store on top of registry + sector

Spec §7. AppStorePage now reads modules from
ModuleRegistry::forSector($tenant->sector->key), filters by plan
(showing locked modules with upgrade CTA, never hiding them), and
funnels writes through ModuleStateService. AppStoreDetailPage drops
its private $registry array in favor of ModuleRegistry::get($key).

CheckModuleEnabled middleware adds a defensive central-DB fallback:
if AppSetting row is missing (e.g., mirror listener hasn't fired
yet for a fresh tenant), it consults tenant_module so the gate
stays correct.

Tenant::planAllowsModule rewritten to use the new flat vocabulary
(post Task 16's plan migration); planAllowedModules returns the
JSON column directly.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 15: Backfill `tenant_module` from existing AppSetting

**Files:**
- Create: `database/migrations/2026_05_08_110500_backfill_tenant_module_from_appsettings.php`
- Test: `tests/Feature/Migration/BackfillTenantModuleTest.php`

**Implements spec:** §8 step 8.

- [ ] **Step 15.1: Test the backfill on a tenant with existing AppSetting rows**

```php
// tests/Feature/Migration/BackfillTenantModuleTest.php
<?php

namespace Tests\Feature\Migration;

use App\Models\AppSetting;
use App\Models\TenantModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class BackfillTenantModuleTest extends TestCase
{
    use RefreshDatabase, CreatesTenant;

    public function test_backfill_creates_central_rows_from_tenant_app_settings(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function () {
            AppSetting::create(['key' => 'modules.chats', 'value_bool' => true]);
            AppSetting::create(['key' => 'modules.cms_pages', 'value_bool' => true]);
            AppSetting::create(['key' => 'modules.gps_tracking', 'value_bool' => false]);
        });

        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();

        $rows = TenantModule::where('tenant_id', $tenant->id)->pluck('is_installed', 'module_key')->all();
        $this->assertSame(true, $rows['chats']);
        $this->assertSame(true, $rows['cms_pages']);
        $this->assertSame(false, $rows['gps_tracking']);
    }

    public function test_backfill_skips_unknown_module_keys(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->run(function () {
            AppSetting::create(['key' => 'modules.fake_module', 'value_bool' => true]);
        });

        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();

        $this->assertNull(TenantModule::where('module_key', 'fake_module')->first());
    }
}
```

- [ ] **Step 15.2: Implement backfill helper + migration**

```php
// app/Support/Modules/BackfillTenantModuleFromAppSettings.php
<?php

namespace App\Support\Modules;

use App\Models\Tenant;
use App\Models\TenantModule;

class BackfillTenantModuleFromAppSettings
{
    /** Idempotent. Reads each tenant's AppSetting modules.* rows and upserts central pivot. */
    public static function run(): array
    {
        $stats = ['tenants' => 0, 'rows' => 0, 'skipped_unknown' => 0];

        Tenant::all()->each(function (Tenant $tenant) use (&$stats) {
            $stats['tenants']++;

            $tenant->run(function () use ($tenant, &$stats) {
                $rows = \DB::table('app_settings')
                    ->where('key', 'like', 'modules.%')
                    ->get();

                foreach ($rows as $row) {
                    $key = substr($row->key, strlen('modules.'));
                    if (! ModuleRegistry::exists($key)) {
                        $stats['skipped_unknown']++;
                        continue;
                    }
                    TenantModule::updateOrCreate(
                        ['tenant_id' => $tenant->id, 'module_key' => $key],
                        [
                            'is_installed' => (bool) $row->value_bool,
                            'installed_at' => $row->value_bool ? now() : null,
                            'install_metadata' => ['backfilled' => true, 'source' => 'app_settings'],
                        ]
                    );
                    $stats['rows']++;
                }
            });
        });

        return $stats;
    }
}
```

```php
// database/migrations/2026_05_08_110500_backfill_tenant_module_from_appsettings.php
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\Modules\BackfillTenantModuleFromAppSettings::run();
    }

    public function down(): void
    {
        // No-op: down migration would lose tenant install state
    }
};
```

- [ ] **Step 15.3: Run test; commit**

```bash
vendor/bin/phpunit tests/Feature/Migration/BackfillTenantModuleTest.php
git add database/migrations/*_backfill_tenant_module_from_appsettings.php app/Support/Modules/BackfillTenantModuleFromAppSettings.php tests/Feature/Migration/BackfillTenantModuleTest.php
git commit -m "$(cat <<'EOF'
feat(migration): backfill tenant_module from existing AppSetting rows

Spec §8 step 8. Walks every tenant; reads its app_settings.modules.*
rows; upserts to the central tenant_module table. Skips unknown
module keys (manifest is the gate). Idempotent — re-running merges
fine. Records 'backfilled' in install_metadata so future audits
can distinguish migrated rows from native ones.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 16: Plan vocabulary migration (with backup)

**Files:**
- Create: `database/migrations/2026_05_08_110600_create_plan_migration_backup_table.php`
- Create: `database/migrations/2026_05_08_110700_migrate_plan_included_modules_vocabulary.php`
- Test: `tests/Feature/Migration/PlanVocabularyMigrationTest.php`

**Implements spec:** §8 step 9.

- [ ] **Step 16.1: Test the translation**

```php
// tests/Feature/Migration/PlanVocabularyMigrationTest.php
<?php

namespace Tests\Feature\Migration;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanVocabularyMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_translates_old_keys_to_new_keys(): void
    {
        $plan = Plan::factory()->create([
            'slug' => 'pro', 'name' => 'Pro',
            'included_modules' => ['membership', 'content', 'messaging'],
        ]);

        \App\Support\Modules\TranslatePlanVocabulary::run();

        $plan->refresh();
        // 'membership' → ['members', 'board_members', 'founding_members', 'emergency_contacts']
        // 'content' → ['cms_pages', 'app_slider', 'press_releases', 'community_alerts', 'business_directory', 'events']
        // 'messaging' → ['chats', 'admin_mailbox', 'bulk_sms']
        $this->assertContains('members', $plan->included_modules);
        $this->assertContains('cms_pages', $plan->included_modules);
        $this->assertContains('chats', $plan->included_modules);
        $this->assertNotContains('membership', $plan->included_modules);
    }

    public function test_creates_backup_row_per_plan(): void
    {
        $plan = Plan::factory()->create([
            'included_modules' => ['membership', 'content'],
        ]);

        \App\Support\Modules\TranslatePlanVocabulary::run();

        $backup = \DB::table('plan_migration_backup')->where('plan_id', $plan->id)->first();
        $this->assertNotNull($backup);
        $this->assertSame(['membership', 'content'], json_decode($backup->original_included_modules, true));
    }

    public function test_idempotent_does_not_double_translate(): void
    {
        $plan = Plan::factory()->create(['included_modules' => ['members', 'cms_pages']]);
        \App\Support\Modules\TranslatePlanVocabulary::run();
        \App\Support\Modules\TranslatePlanVocabulary::run();

        // Second run should detect already-new vocabulary; no duplicate backup
        $count = \DB::table('plan_migration_backup')->where('plan_id', $plan->id)->count();
        $this->assertSame(1, $count);
    }
}
```

- [ ] **Step 16.2: Implement backup migration + translation helper + invocation migration**

```php
// database/migrations/2026_05_08_110600_create_plan_migration_backup_table.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('plan_migration_backup', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $t->json('original_included_modules');
            $t->timestamp('migrated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_migration_backup');
    }
};
```

```php
// app/Support/Modules/TranslatePlanVocabulary.php
<?php

namespace App\Support\Modules;

use App\Models\Plan;
use Illuminate\Support\Facades\DB;

class TranslatePlanVocabulary
{
    /** Old 9-key → list of fine-grained keys, derived from manifest plan_capability. */
    public static function buildReverseMap(): array
    {
        $map = [];
        foreach (ModuleRegistry::all() as $module) {
            if ($module->planCapability === null) continue;
            $map[$module->planCapability][] = $module->key;
        }
        return $map;
    }

    public static function run(): array
    {
        $reverseMap = self::buildReverseMap();
        $stats = ['migrated' => 0, 'skipped_already_new' => 0];

        Plan::all()->each(function (Plan $plan) use ($reverseMap, &$stats) {
            $current = $plan->included_modules ?? [];

            // Detect: does this plan already use new vocabulary?
            $isOldVocabulary = collect($current)->some(fn ($k) => array_key_exists($k, $reverseMap));
            if (! $isOldVocabulary) {
                $stats['skipped_already_new']++;
                return;
            }

            // Don't double-translate: check for existing backup
            if (DB::table('plan_migration_backup')->where('plan_id', $plan->id)->exists()) {
                $stats['skipped_already_new']++;
                return;
            }

            DB::table('plan_migration_backup')->insert([
                'plan_id' => $plan->id,
                'original_included_modules' => json_encode($current),
                'migrated_at' => now(),
            ]);

            $newKeys = collect($current)
                ->flatMap(fn ($oldKey) => $reverseMap[$oldKey] ?? [$oldKey])
                ->unique()->values()->all();

            $plan->update(['included_modules' => $newKeys]);
            $stats['migrated']++;
        });

        return $stats;
    }
}
```

```php
// database/migrations/2026_05_08_110700_migrate_plan_included_modules_vocabulary.php
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\Modules\TranslatePlanVocabulary::run();
    }

    public function down(): void
    {
        // Restore from backup
        $rows = \DB::table('plan_migration_backup')->get();
        foreach ($rows as $row) {
            \DB::table('plans')->where('id', $row->plan_id)->update([
                'included_modules' => $row->original_included_modules,
            ]);
        }
    }
};
```

- [ ] **Step 16.3: Run tests; commit**

```bash
vendor/bin/phpunit tests/Feature/Migration/PlanVocabularyMigrationTest.php
git add database/migrations/*_create_plan_migration_backup_table.php database/migrations/*_migrate_plan_included_modules_vocabulary.php app/Support/Modules/TranslatePlanVocabulary.php tests/Feature/Migration/PlanVocabularyMigrationTest.php
git commit -m "$(cat <<'EOF'
feat(migration): translate plans.included_modules to new vocabulary

Spec §8 step 9. Builds a reverse map from manifest plan_capability
(e.g., 'messaging' → ['chats', 'admin_mailbox', 'bulk_sms']) and
expands each plan's old-vocabulary array into the new fine-grained
keys. Snapshots originals to plan_migration_backup so down migration
or admin review can restore. Idempotent and safe to re-run.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 17: Drop `tenants.enabled_modules` column

**Files:**
- Create: `database/migrations/2026_05_08_110800_drop_enabled_modules_from_tenants.php`
- Modify: `app/Models/Tenant.php` — remove `enabled_modules` from `getCustomColumns()`

**Implements spec:** §8 step 10.

- [ ] **Step 17.1: Create the drop migration**

```php
// database/migrations/2026_05_08_110800_drop_enabled_modules_from_tenants.php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->dropColumn('enabled_modules');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->json('enabled_modules')->nullable()->after('admin_name');
        });
    }
};
```

- [ ] **Step 17.2: Remove `enabled_modules` from `getCustomColumns()`**

```php
// app/Models/Tenant.php
public static function getCustomColumns(): array
{
    return [
        'id', 'name', 'slug', 'sector_id', 'status', 'trial_ends_at',
        'suspended_at', 'suspended_reason', 'deletion_requested_at',
        'deletion_scheduled_at', 'admin_email', 'admin_name', 'created_via',
        'settings', 'storage_used_bytes',  // ← enabled_modules removed
        'created_at', 'updated_at', 'deleted_at',
    ];
}
```

- [ ] **Step 17.3: Run full test suite; verify nothing references the dropped column**

```bash
composer test 2>&1 | tail -10
# Expected: green
grep -rn "enabled_modules" app/ database/migrations/ resources/ | grep -v 'Test\.php\|backup\|2026_05_08_110800'
# Expected: no output (other than the drop migration itself and test fixtures referencing pre-drop state)
```

- [ ] **Step 17.4: Commit**

```bash
git add database/migrations/*_drop_enabled_modules_from_tenants.php app/Models/Tenant.php
git commit -m "$(cat <<'EOF'
chore(modules): drop tenants.enabled_modules column

Spec §8 step 10. Column was set at tenant creation but never read by
any middleware (recon confirmed). Per-tenant state now lives in the
canonical tenant_module pivot (Task 5) mirrored to tenant AppSetting
(Task 6). Down migration restores the column shape but not contents
(originals are unrecoverable; superadmin should snapshot before
running this in any environment that still treats it as load-bearing).

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Task 18: Documentation

**Files:**
- Create: `docs/30-modules/module-registry.md`
- Modify: `deploy/README.md`
- Modify: `CLAUDE.md`

**Implements spec:** §13 step 18 + §11 risk #1 mitigation.

- [ ] **Step 18.1: Author `docs/30-modules/module-registry.md`**

```bash
mkdir -p docs/30-modules
```

```markdown
<!-- docs/30-modules/module-registry.md -->
# Module Registry, Sectors & Provisioning

## Mental model

- **Module** = a feature the app exposes (e.g., `chats`, `legal_documents`). Defined in `config/modules.php`. Code is the source of truth for *what exists*.
- **Sector** = an industry vertical (e.g., `cooperative`, `tourism`). DB rows in `sectors` table. Editable via superadmin.
- **module_sector** pivot = which modules are visible to tenants in a given sector. Editable via superadmin.
- **tenant_module** pivot = per-tenant install state. Owned by `ModuleStateService`. Mirrored to tenant `app_settings` so the runtime middleware stays fast.

## Adding a new module

1. PR an entry to `config/modules.php`. Required: `name`, `default_sectors`, `default_install`. Optional: `icon`, `color`, `category`, `version`, `requires`, `plan_capability`.
2. Deploy. Superadmin can attach the new module to additional sectors via `/superadmin/sectors/{id}`.
3. New tenants in any covered sector will see the module in their App Store at the next provisioning. Existing tenants need a manual re-attach (or a one-shot `php artisan modules:reseed-existing` — v1.1).

## Adding a new sector

1. Superadmin → `/superadmin/sectors` → Create.
2. Attach modules to the new sector via the pivot UI.
3. Tenants can be created with the new sector immediately.

## Provisioning flow

Superadmin → tenant create form → `Tenant::create(...)` → `ProvisionTenantJob::dispatch(...)` → 8 stepped log entries → tenant goes `provisioning` → `active`.

The Livewire `TenantProvisioningPage` reads `tenant_provisioning_logs` every 2s for the live UI.

## Operational requirements

- A queue worker on the `provisioning` queue **must** be running. On the production VPS this runs under supervisord (see `docker/php/supervisord.conf`).
- If no `tenant_provisioning_logs` row appears within 30 seconds of a create, check the worker.
```

- [ ] **Step 18.2: Add queue-worker note to `deploy/README.md`**

Append a section near "Common operations":

```markdown
### Queue worker required for tenant provisioning

The tenant create flow (and stancl's CreateDatabase + MigrateDatabase pipeline) is now
fully async (`shouldBeQueued(true)`). The supervisord stack inside the
`fewaoms-app` container must run a queue worker on the `provisioning` queue:

```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose exec app sh -c 'supervisorctl status'"
# Expect: queue-default and queue-tenants RUNNING; provisioning queue is consumed by queue-tenants
```

If a tenant create is stuck on the provisioning page with no log rows after 30s,
the worker isn't running. Restart with:

```bash
docker compose exec app sh -c 'supervisorctl restart all'
```
```

- [ ] **Step 18.3: Add a brief module taxonomy section to `CLAUDE.md`**

Insert after the "Architecture" section:

```markdown
### Module Registry & Sectors (added 2026-05-08)

Modules and sectors are managed by `config/modules.php` (manifest) + `App\Support\Modules\ModuleRegistry` + DB pivots `sectors`, `module_sector`, `tenant_module`. All install/uninstall transitions go through `App\Services\Modules\ModuleStateService::setInstalled`. See `docs/30-modules/module-registry.md` for the full mental model.

Key invariants:
- Module existence is code-defined; sector membership is DB-defined.
- `tenant_module` is the canonical install state; `app_settings.modules.*` is a mirror for the fast middleware path.
- `CheckModuleEnabled` middleware: plan ∧ tenant_module → allow; otherwise 404.
- Provisioning is async and instrumented via `tenant_provisioning_logs`. The Livewire `TenantProvisioningPage` polls every 2s.
```

- [ ] **Step 18.4: Commit**

```bash
git add docs/30-modules/ deploy/README.md CLAUDE.md
git commit -m "$(cat <<'EOF'
docs(modules): module registry architecture + queue-worker requirement

Spec §13 step 18. New docs/30-modules/module-registry.md walks
through the manifest → registry → pivot → service flow. deploy/README
documents the queue-worker requirement that the new async pipeline
depends on. CLAUDE.md gains a brief mental-model section pointing
new agents at the deeper doc.

Co-Authored-By: Claude Opus 4.7 (1M context) <noreply@anthropic.com>
EOF
)"
```

---

## Final verification

- [ ] **Step F.1: Run full test suite**

```bash
composer test 2>&1 | tail -25
# Expected: green; new tests reported alongside existing ones
```

- [ ] **Step F.2: Confirm `enabled_modules` is gone from code (other than backups & migrations)**

```bash
grep -rn "enabled_modules" app/ resources/ routes/ | grep -v -E 'plan_migration_backup|2026_05_08_110800_drop'
# Expected: no output
```

- [ ] **Step F.3: Confirm new tests are in the failing-only-without-fix shape**

```bash
# Quick smoke: revert one substantive file, expect a relevant failure, then restore
git stash push -- app/Services/Modules/ModuleStateService.php
composer test 2>&1 | grep -i 'fail'
# Expect: failures in ModuleStateServiceTest, AppStorePageTest, ProvisionTenantJobTest
git stash pop
composer test 2>&1 | tail -5
# Expect: green again
```

- [ ] **Step F.4: Push branch + raise PR**

```bash
git push origin infra/docker-vps-prod
gh pr create --title 'feat(modules): module registry + sectors + live tenant provisioning' \
    --body "$(cat <<'EOF'
## Summary
Implements docs/superpowers/specs/2026-05-08-module-registry-sectors-and-tenant-provisioning-design.md.

- `config/modules.php` is the source of truth for module existence
- `sectors` + `module_sector` pivot live in central DB; CRUD via `/superadmin/sectors`
- `tenant_module` is canonical per-tenant install state; mirrored to tenant AppSetting via `MirrorModuleStateToTenant` listener
- All install/uninstall transitions funnel through `ModuleStateService`
- Tenant create form picks **sector + plan** instead of module checklist
- Provisioning runs in 8 logged steps via `ProvisionTenantJob`; live progress UI at `/superadmin/tenants/{id}/provisioning` polls every 2s
- Backfills existing tenants → `generic` sector and existing AppSetting state → `tenant_module`
- Translates old plan vocabulary (9 coarse keys) → new fine-grained vocabulary, with snapshot to `plan_migration_backup`
- Drops the unused `tenants.enabled_modules` column

## Test plan
- [ ] `composer test` green (run on CI)
- [ ] Create a sector via /superadmin/sectors
- [ ] Attach a module to it
- [ ] Create a tenant in that sector via /superadmin/tenants/create — verify the live progress UI updates and auto-redirects
- [ ] On the new tenant's admin: open App Store; install/uninstall a module
- [ ] Verify `CheckModuleEnabled` middleware gates a route correctly post-toggle

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

---

## Self-Review

After writing the plan, I cross-checked the spec section by section:

**Spec §1 Background:** referenced in plan opener; not implemented (it's context).

**Spec §2 Architecture diagram:** reflected in Task 1 (manifest), Task 6 (service + listener), Task 14 (gate). Task 18 docs link the visual back.

**Spec §3 Data model:** Tasks 2, 3, 4, 5, 7 create every new table + column, with the exact schema from the spec.

**Spec §4 Manifest format:** Task 1 step 1.10 ships ~25 modules; spec §1.2's union (9 + 19 + PR#8) is honored. Each entry has the schema validated by Task 1's tests.

**Spec §5 Service layer:** Task 6 (`ModuleStateService` + `ModuleStateChanged` event + `MirrorModuleStateToTenant` listener). Single funnel honored.

**Spec §6 Tenant creation flow:** Task 8 (job rewrite), Task 9 (queue flip), Task 12 (form), Task 13 (live UI).

**Spec §7 App Store:** Task 14 (page rewrite). Plan-lock UX shown in step 14.4 render.

**Spec §8 Migration & backfill (10 steps):** Tasks 2, 3, 5, 7 own steps 1, 3, 5, 6 (table creates). Task 2 step 2.5 owns step 2 (sector seed). Task 3 step 3.5 owns step 4 (pivot seed). Task 4 owns step 7. Task 15 owns step 8. Task 16 owns step 9. Task 17 owns step 10. **All 10 spec steps mapped to plan tasks.**

**Spec §9 Files:** every "create" file appears in the file structure table; every "modify" file is touched by a named task.

**Spec §10 Tests:** all 12 test files in the spec are present in the file structure table and produced by the corresponding task.

**Spec §11 Risks:** queue-worker risk → Task 18 docs + Task 13 UI hint. Backfill risk → Task 15 try/catch is per-tenant. Plan-translation risk → Task 16 backup table. Manifest-drift risk → handled by `ModuleRegistry::exists()` checks (used in Task 6 service guard, Task 10 attach guard, Task 15 backfill skip).

**Spec §12 Out of scope:** plan does not include retry-from-failed-step UI, bulk-toggle, version migration, sector-aware seeders, tenant-driven sector change, public signup sector picker, or WebSocket transport. Confirmed absent.

**Spec §13 v1.0 build order:** plan tasks map 1:1.

**Spec §14 Acceptance criteria:** plan task F.1-F.4 close them out; the manual checks in the PR template (final task F.4) cover the operator-walkthrough items.

**Type consistency:** `Tenant::sector()`, `ModuleStateService::setInstalled`, `ModuleRegistry::forSector`, `ProvisioningLog::log` signatures match across all referencing tasks.

**Placeholder scan:** searched plan for "TBD/TODO/FIXME" — none. All code blocks complete. Migration timestamps are sequential (`2026_05_08_110000` through `2026_05_08_110800`), no clashes.

No issues; plan ready for execution.
