# API Tester — Multi-Tenant Picker, Self-Service Credentials, Swagger Docs, Layout Polish — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the hard-coded `test.fewaoms.com` target in the superadmin API tester with a per-superadmin tenant picker, expose seed-and-rotate from the UI for any tenant, rewrite the Docs tab in Swagger-style cards, widen the endpoint list 25 %, and ship a 2 px scrollbar utility for the tester panes.

**Architecture:** Introduce a `TargetTenantResolver` service that is the single source of truth for "which tenant does the tester point at," and a `TesterCredentialSeeder` service that the existing artisan seeder and the new Livewire UI both call. Migrate every consumer of `config('platform.api_tester.target_tenant_domain')` in the tester namespace to the resolver. UI is layered: new picker control on the existing header strip, new "Seed tester users" action on the Tokens tab, full rewrite of the Docs tab view, CSS additions for the thin scrollbar.

**Tech Stack:** PHP 8.3 · Laravel 12 · Livewire 3 · Sanctum · stancl/tenancy · Tailwind v4 · MySQL · PHPUnit 11

**Spec:** [`docs/superpowers/specs/2026-05-12-api-tester-multi-tenant-and-docs-polish-design.md`](../specs/2026-05-12-api-tester-multi-tenant-and-docs-polish-design.md)

**Working directory:** all commands assume CWD is the Laravel root (`web/`).

---

## Task 1: Migration — `superadmin_users.preferred_api_tester_tenant_id`

**Files:**
- Create: `database/migrations/2026_05_12_120000_add_preferred_api_tester_tenant_id_to_superadmin_users.php`
- Modify: `app/Models/SuperadminUser.php` (add to `$fillable`)
- Test: `tests/Feature/Superadmin/Apis/SuperadminUserPreferredTenantTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/SuperadminUserPreferredTenantTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperadminUserPreferredTenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_preferred_api_tester_tenant_id_is_fillable_and_persists(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-pref-test',
            'name' => 'Pref Test',
            'slug' => 'pref-test',
            'status' => 'active',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);

        $this->assertSame($tenant->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_preferred_tenant_clears_when_tenant_deleted(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-pref-cascade',
            'name' => 'Cascade',
            'slug' => 'cascade',
            'status' => 'active',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'B',
            'email' => 'b+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);

        $tenant->forceDelete();

        $this->assertNull($admin->fresh()->preferred_api_tester_tenant_id);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SuperadminUserPreferredTenantTest`
Expected: FAIL with `SQLSTATE … Unknown column 'preferred_api_tester_tenant_id'`.

- [ ] **Step 3: Write the migration**

Create `database/migrations/2026_05_12_120000_add_preferred_api_tester_tenant_id_to_superadmin_users.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('superadmin_users', function (Blueprint $table) {
            $table->string('preferred_api_tester_tenant_id')->nullable()->after('is_active');
            $table->foreign('preferred_api_tester_tenant_id')
                ->references('id')->on('tenants')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('superadmin_users', function (Blueprint $table) {
            $table->dropForeign(['preferred_api_tester_tenant_id']);
            $table->dropColumn('preferred_api_tester_tenant_id');
        });
    }
};
```

Note: the FK column is `string` because `tenants.id` is a string slug in stancl/tenancy (see existing `Tenant::create(['id' => '…'])` calls). Verify by reading `database/migrations/*create_tenants*` — match its `id` column type.

- [ ] **Step 4: Add to model fillable**

Modify `app/Models/SuperadminUser.php` — append `'preferred_api_tester_tenant_id'` to the `$fillable` array:

```php
protected $fillable = [
    'name',
    'email',
    'password',
    'is_active',
    'preferred_api_tester_tenant_id',
];
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test --filter=SuperadminUserPreferredTenantTest`
Expected: PASS, 2 tests, 2 assertions OK.

- [ ] **Step 6: Commit**

```bash
git add database/migrations/2026_05_12_120000_add_preferred_api_tester_tenant_id_to_superadmin_users.php \
        app/Models/SuperadminUser.php \
        tests/Feature/Superadmin/Apis/SuperadminUserPreferredTenantTest.php
git commit -m "feat(api-tester): persist preferred tenant on superadmin_users"
```

---

## Task 2: `TargetTenantResolver` service

**Files:**
- Create: `app/Services/Superadmin/ApiTester/TargetTenantResolver.php`
- Test: `tests/Feature/Superadmin/Apis/TargetTenantResolverTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/TargetTenantResolverTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TargetTenantResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_preference_when_set(): void
    {
        $tenant = $this->makeTenant('pref-x', 'pref-x.test', isSystem: false);
        $admin = $this->makeAdmin(prefTenantId: $tenant->id);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($tenant->id, $resolved->id);
    }

    public function test_falls_back_to_config_matched_tenant_when_no_preference(): void
    {
        $configTenant = $this->makeTenant('cfg', 'test.fewaoms.com', isSystem: true);
        $this->makeTenant('other', 'other.test', isSystem: false);
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'test.fewaoms.com']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($configTenant->id, $resolved->id);
    }

    public function test_falls_back_to_first_system_tenant_when_config_tenant_missing(): void
    {
        $this->makeTenant('regular-z', 'z.test', isSystem: false, name: 'Z');
        $system = $this->makeTenant('system-a', 'system.test', isSystem: true, name: 'A');
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'nonexistent.test']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($system->id, $resolved->id);
    }

    public function test_falls_back_to_first_active_tenant_when_no_system_tenant(): void
    {
        $alpha = $this->makeTenant('alpha', 'alpha.test', isSystem: false, name: 'Alpha');
        $this->makeTenant('beta', 'beta.test', isSystem: false, name: 'Beta');
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'nope.test']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($alpha->id, $resolved->id);
    }

    public function test_current_domain_returns_primary_domain(): void
    {
        $tenant = $this->makeTenant('dom-x', 'dom-x.test', isSystem: true);
        $admin = $this->makeAdmin(prefTenantId: $tenant->id);

        $this->assertSame('dom-x.test', app(TargetTenantResolver::class)->currentDomain($admin));
    }

    public function test_list_available_returns_system_first_then_alpha(): void
    {
        $this->makeTenant('z-regular', 'z-reg.test', isSystem: false, name: 'Zulu');
        $this->makeTenant('m-system', 'm-sys.test', isSystem: true, name: 'Mike');
        $this->makeTenant('a-regular', 'a-reg.test', isSystem: false, name: 'Alpha');

        $list = app(TargetTenantResolver::class)->listAvailable()->pluck('id')->all();

        $this->assertSame(['m-system', 'a-regular', 'z-regular'], $list);
    }

    public function test_set_for_actor_persists(): void
    {
        $tenant = $this->makeTenant('persist', 'p.test', isSystem: false);
        $admin = $this->makeAdmin();

        app(TargetTenantResolver::class)->setForActor($admin, $tenant);

        $this->assertSame($tenant->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_throws_when_no_tenants_exist(): void
    {
        $admin = $this->makeAdmin();

        $this->expectException(\RuntimeException::class);

        app(TargetTenantResolver::class)->current($admin);
    }

    private function makeTenant(string $id, string $domain, bool $isSystem = false, ?string $name = null): Tenant
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => $name ?? ucfirst($id),
            'slug' => $id,
            'status' => 'active',
            'is_system' => $isSystem,
        ]);
        $tenant->domains()->create(['domain' => $domain]);
        return $tenant;
    }

    private function makeAdmin(?string $prefTenantId = null): SuperadminUser
    {
        return SuperadminUser::create([
            'name' => 'Admin',
            'email' => 'admin+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $prefTenantId,
        ]);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TargetTenantResolverTest`
Expected: FAIL with `Class "App\Services\Superadmin\ApiTester\TargetTenantResolver" not found`.

- [ ] **Step 3: Write the service**

Create `app/Services/Superadmin/ApiTester/TargetTenantResolver.php`:

```php
<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use RuntimeException;

class TargetTenantResolver
{
    public function current(?SuperadminUser $actor = null): Tenant
    {
        $actor ??= auth('superadmin')->user();

        if ($actor?->preferred_api_tester_tenant_id) {
            $tenant = Tenant::find($actor->preferred_api_tester_tenant_id);
            if ($tenant) {
                return $tenant;
            }
        }

        return $this->fallback();
    }

    public function currentDomain(?SuperadminUser $actor = null): string
    {
        return $this->primaryDomainFor($this->current($actor));
    }

    /** @return Collection<int, Tenant> */
    public function listAvailable(): Collection
    {
        return Tenant::where('status', 'active')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->with(['domains' => fn ($q) => $q->orderBy('id')->limit(1)])
            ->get();
    }

    public function setForActor(SuperadminUser $actor, Tenant $tenant): void
    {
        $actor->update(['preferred_api_tester_tenant_id' => $tenant->id]);
    }

    public function primaryDomainFor(Tenant $tenant): string
    {
        $domain = $tenant->domains()->orderBy('id')->first();
        if (! $domain) {
            throw new RuntimeException("Tenant {$tenant->id} has no domains.");
        }
        return $domain->domain;
    }

    private function fallback(): Tenant
    {
        $configDomain = config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');
        $byConfig = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $configDomain))->first();
        if ($byConfig) {
            return $byConfig;
        }

        $systemTenant = Tenant::where('status', 'active')->where('is_system', true)->orderBy('name')->first();
        if ($systemTenant) {
            return $systemTenant;
        }

        $any = Tenant::where('status', 'active')->orderBy('name')->first();
        if ($any) {
            return $any;
        }

        throw new RuntimeException('No tenants available for API tester.');
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TargetTenantResolverTest`
Expected: PASS, 8 tests OK.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Superadmin/ApiTester/TargetTenantResolver.php \
        tests/Feature/Superadmin/Apis/TargetTenantResolverTest.php
git commit -m "feat(api-tester): add TargetTenantResolver service"
```

---

## Task 3: `TesterCredentialSeeder` service + refactor existing seeder

**Files:**
- Create: `app/Services/Superadmin/ApiTester/TesterCredentialSeeder.php`
- Modify: `database/seeders/ApiTesterTestTenantSeeder.php`
- Test: `tests/Feature/Superadmin/Apis/TesterCredentialSeederTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/TesterCredentialSeederTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TesterCredentialSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_three_credentials_for_a_tenant(): void
    {
        $tenant = $this->makeTenant('seed-a', 'seed-a.test', 'seed-a');

        $count = app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(3, $count);

        $labels = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('label')->sort()->values()->all();

        $this->assertSame(['Member', 'Staff', 'Superadmin'], $labels);
    }

    public function test_emails_are_per_tenant_slug(): void
    {
        $tenant = $this->makeTenant('seed-b', 'seed-b.test', 'seed-b');

        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $emails = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('username')->sort()->values()->all();

        $this->assertSame([
            'tester-admin@seed-b.test',
            'tester-member@seed-b.test',
            'tester-staff@seed-b.test',
        ], $emails);
    }

    public function test_is_idempotent(): void
    {
        $tenant = $this->makeTenant('seed-c', 'seed-c.test', 'seed-c');

        app(TesterCredentialSeeder::class)->seedFor($tenant);
        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(3, TenantTestCredential::where('tenant_id', $tenant->id)->count());

        tenancy()->initialize($tenant);
        $userCount = User::whereIn('email', [
            'tester-admin@seed-c.test',
            'tester-staff@seed-c.test',
            'tester-member@seed-c.test',
        ])->count();
        tenancy()->end();

        $this->assertSame(3, $userCount);
    }

    public function test_writes_audit_row(): void
    {
        $tenant = $this->makeTenant('seed-d', 'seed-d.test', 'seed-d');

        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(
            1,
            TenantSecretAudit::where('tenant_id', $tenant->id)
                ->where('action', 'tester_credentials_seeded')
                ->count()
        );
    }

    private function makeTenant(string $id, string $domain, string $slug): Tenant
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $slug,
            'status' => 'active',
            'is_system' => true,
        ]);
        $tenant->domains()->create(['domain' => $domain]);
        return $tenant;
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TesterCredentialSeederTest`
Expected: FAIL with `Class "App\Services\Superadmin\ApiTester\TesterCredentialSeeder" not found`.

- [ ] **Step 3: Write the service**

Create `app/Services/Superadmin/ApiTester/TesterCredentialSeeder.php`:

```php
<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use Illuminate\Support\Str;

class TesterCredentialSeeder
{
    /**
     * @var array<int, array{label: string, role: string}>
     */
    private const USERS = [
        ['label' => 'Superadmin', 'role' => 'admin'],
        ['label' => 'Staff',      'role' => 'staff'],
        ['label' => 'Member',     'role' => 'member'],
    ];

    public function seedFor(Tenant $tenant): int
    {
        tenancy()->initialize($tenant);
        try {
            foreach (self::USERS as $u) {
                $this->ensureTesterUser($tenant, $u);
            }
        } finally {
            tenancy()->end();
        }

        TenantSecretAudit::create([
            'tenant_id' => $tenant->id,
            'secret_key' => 'tester_credentials',
            'action' => 'tester_credentials_seeded',
            'actor_id' => optional(auth('superadmin')->user())->id,
            'actor_type' => 'superadmin',
            'created_at' => now(),
        ]);

        return count(self::USERS);
    }

    /**
     * @param  array{label: string, role: string}  $u
     */
    private function ensureTesterUser(Tenant $tenant, array $u): void
    {
        $email = sprintf('tester-%s@%s.test', $u['role'], $tenant->slug);

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'API Tester — '.$u['label'],
                'password' => bcrypt(Str::random(32)),
                'is_admin' => $u['role'] === 'admin',
                'is_member' => $u['role'] === 'member',
                'is_active' => true,
            ]
        );

        $user->tokens()->delete();
        $token = $user->createToken('api-tester-'.strtolower($u['label']))->plainTextToken;

        TenantTestCredential::updateOrCreate(
            ['tenant_id' => $tenant->id, 'label' => $u['label']],
            [
                'username' => $email,
                'token_encrypted' => $token,
                'last_rotated_at' => now(),
                'is_default' => $u['label'] === 'Staff',
            ]
        );
    }
}
```

- [ ] **Step 4: Refactor `ApiTesterTestTenantSeeder` to delegate**

Replace the body of `database/seeders/ApiTesterTestTenantSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Database\Seeder;

class ApiTesterTestTenantSeeder extends Seeder
{
    private const DOMAIN = 'test.fewaoms.com';

    public function run(): void
    {
        $tenant = $this->ensureTenant();
        $tenant->update(['is_system' => true]);

        app(TesterCredentialSeeder::class)->seedFor($tenant);
    }

    private function ensureTenant(): Tenant
    {
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', self::DOMAIN))->first();
        if ($tenant) {
            return $tenant;
        }

        $tenant = Tenant::create([
            'id' => 'api-test-tenant',
            'name' => 'API Test Tenant',
            'slug' => 'api-test',
            'status' => 'active',
            'is_system' => true,
        ]);
        $tenant->domains()->create(['domain' => self::DOMAIN]);
        return $tenant;
    }
}
```

- [ ] **Step 5: Run new tests + ensure existing seeder test still passes**

Run: `php artisan test --filter=TesterCredentialSeederTest`
Expected: PASS, 4 tests.

Run: `php artisan test --filter=ApiTesterTestTenantSeederTest`
Expected: PASS (existing test must not break — emails are now `tester-admin@api-test.test`-style for new test tenants; if the existing test checks email format, update the existing test to match. The 3 existing assertions in `ApiTesterTestTenantSeederTest` only check tenant existence, is_system, and labels — all still hold).

- [ ] **Step 6: Commit**

```bash
git add app/Services/Superadmin/ApiTester/TesterCredentialSeeder.php \
        database/seeders/ApiTesterTestTenantSeeder.php \
        tests/Feature/Superadmin/Apis/TesterCredentialSeederTest.php
git commit -m "feat(api-tester): extract TesterCredentialSeeder service with per-tenant emails"
```

---

## Task 4: `ApiTestRunner` accepts `$targetDomain` argument

**Files:**
- Modify: `app/Services/Superadmin/ApiTester/ApiTestRunner.php`
- Test: `tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php` (extend)

- [ ] **Step 1: Add the failing test**

Append to `tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php` inside the existing test class (find the closing `}` of the class and insert before it):

```php
public function test_run_targets_provided_domain_not_config_default(): void
{
    \Illuminate\Support\Facades\Http::fake([
        'other-tenant.test/*' => \Illuminate\Support\Facades\Http::response(['ok' => true], 200),
        'test.fewaoms.com/*' => \Illuminate\Support\Facades\Http::response(['wrong' => true], 500),
    ]);

    $endpoint = \App\Models\ApiEndpoint::create([
        'method' => 'GET',
        'uri' => 'api/v1/ping',
        'tag' => 'Health',
        'middleware' => [],
        'auth_required' => false,
        'path_params' => [],
        'last_synced_at' => now(),
    ]);

    $admin = \App\Models\SuperadminUser::create([
        'name' => 'X',
        'email' => 'x+'.uniqid().'@fewaoms.test',
        'password' => bcrypt('x'),
        'is_active' => true,
    ]);

    $result = app(\App\Services\Superadmin\ApiTester\ApiTestRunner::class)->run(
        endpoint: $endpoint,
        pathParams: [],
        queryParams: [],
        headers: [],
        body: null,
        runAs: 'anonymous',
        customToken: null,
        dryRun: false,
        actor: $admin,
        targetDomain: 'other-tenant.test',
    );

    $this->assertSame(200, $result->status);
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=ApiTestRunnerTest::test_run_targets_provided_domain_not_config_default`
Expected: FAIL with `Unknown named parameter $targetDomain` or similar.

- [ ] **Step 3: Update `ApiTestRunner::run` signature and internals**

Modify `app/Services/Superadmin/ApiTester/ApiTestRunner.php`:

Find the `run` method signature (line ~24) and add the parameter:

```php
public function run(
    ApiEndpoint $endpoint,
    array $pathParams,
    array $queryParams,
    array $headers,
    string|array|null $body,
    string $runAs,
    ?string $customToken,
    bool $dryRun,
    SuperadminUser $actor,
    ?string $targetDomain = null,
): ApiTestResult {
    $domain = $targetDomain
        ?? config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');
```

Find the `resolveTokenFor` call inside `run` (the `match (true) { ... default => $this->resolveTokenFor($runAs, $domain) }`) — it already passes `$domain`, no change needed there.

`resolveTokenFor` already takes `$domain` as a parameter — no change needed.

The default `null` keeps backward compatibility for callers not yet updated. Later tasks will pass the resolver's domain explicitly.

- [ ] **Step 4: Run new test and the full runner suite to verify nothing broke**

Run: `php artisan test --filter=ApiTestRunnerTest`
Expected: PASS, all existing tests + new test.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Superadmin/ApiTester/ApiTestRunner.php \
        tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php
git commit -m "feat(api-tester): runner accepts explicit targetDomain arg"
```

---

## Task 5: `TryItTab` uses resolver for runner + curl + autoselect

**Files:**
- Modify: `app/Livewire/Superadmin/System/Apis/Tabs/TryItTab.php`
- Test: `tests/Feature/Superadmin/Apis/TryItTabTest.php` (extend)

- [ ] **Step 1: Write the failing test**

Append to `tests/Feature/Superadmin/Apis/TryItTabTest.php`:

```php
public function test_send_uses_resolver_target_domain(): void
{
    $tenant = \App\Models\Tenant::create([
        'id' => 'tryit-target',
        'name' => 'TryIt Target',
        'slug' => 'tryit-target',
        'status' => 'active',
        'is_system' => true,
    ]);
    $tenant->domains()->create(['domain' => 'tryit-target.test']);

    $admin = \App\Models\SuperadminUser::create([
        'name' => 'A',
        'email' => 'a+'.uniqid().'@fewaoms.test',
        'password' => bcrypt('x'),
        'is_active' => true,
        'preferred_api_tester_tenant_id' => $tenant->id,
    ]);
    $this->actingAs($admin, 'superadmin');

    $endpoint = \App\Models\ApiEndpoint::create([
        'method' => 'GET',
        'uri' => 'api/v1/ping',
        'tag' => 'Health',
        'middleware' => [],
        'auth_required' => false,
        'path_params' => [],
        'last_synced_at' => now(),
    ]);

    \Illuminate\Support\Facades\Http::fake([
        'tryit-target.test/*' => \Illuminate\Support\Facades\Http::response(['ok' => true], 200),
    ]);

    \Livewire\Livewire::test(\App\Livewire\Superadmin\System\Apis\Tabs\TryItTab::class, ['endpointId' => $endpoint->id])
        ->set('runAs', 'anonymous')
        ->call('send')
        ->assertSet('responseStatus', 200);

    \Illuminate\Support\Facades\Http::assertSent(fn ($req) =>
        str_starts_with($req->url(), 'https://tryit-target.test/'));
}

public function test_curl_uses_resolver_target_domain(): void
{
    $tenant = \App\Models\Tenant::create([
        'id' => 'curl-target',
        'name' => 'Curl Target',
        'slug' => 'curl-target',
        'status' => 'active',
        'is_system' => true,
    ]);
    $tenant->domains()->create(['domain' => 'curl-target.test']);

    $admin = \App\Models\SuperadminUser::create([
        'name' => 'A',
        'email' => 'a+'.uniqid().'@fewaoms.test',
        'password' => bcrypt('x'),
        'is_active' => true,
        'preferred_api_tester_tenant_id' => $tenant->id,
    ]);
    $this->actingAs($admin, 'superadmin');

    $endpoint = \App\Models\ApiEndpoint::create([
        'method' => 'GET',
        'uri' => 'api/v1/ping',
        'tag' => 'Health',
        'middleware' => [],
        'auth_required' => false,
        'path_params' => [],
        'last_synced_at' => now(),
    ]);

    $component = \Livewire\Livewire::test(\App\Livewire\Superadmin\System\Apis\Tabs\TryItTab::class, ['endpointId' => $endpoint->id]);
    $curl = $component->instance()->curl;

    $this->assertStringContainsString('https://curl-target.test/', $curl);
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=TryItTabTest`
Expected: FAIL on the two new tests (calls still go to `test.fewaoms.com`).

- [ ] **Step 3: Update `TryItTab` to use the resolver**

Modify `app/Livewire/Superadmin/System/Apis/Tabs/TryItTab.php`:

Add the import near the existing `use` statements:

```php
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
```

Replace `autoSelectRunAs`:

```php
private function autoSelectRunAs(ApiEndpoint $endpoint): string
{
    if (! $endpoint->auth_required) {
        return 'anonymous';
    }

    $domain = app(TargetTenantResolver::class)->currentDomain();
    $cred = TenantTestCredential::query()
        ->whereHas('tenant.domains', fn ($q) => $q->where('domain', $domain))
        ->orderBy('label')
        ->first();

    return $cred ? strtolower($cred->label) : 'anonymous';
}
```

Replace the `send` method's `$runner->run(...)` call to pass `targetDomain`:

```php
public function send(ApiTestRunner $runner): void
{
    $endpoint = ApiEndpoint::findOrFail($this->endpointId);

    $bodyDecoded = null;
    if (in_array($endpoint->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && trim($this->body) !== '') {
        $bodyDecoded = json_decode($this->body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->dispatch(
                'toast',
                type: 'error',
                message: 'Body is not valid JSON: '.json_last_error_msg(),
            );

            return;
        }
    }

    $result = $runner->run(
        endpoint: $endpoint,
        pathParams: $this->pathParams,
        queryParams: $this->collectKvPairs($this->queryParams),
        headers: $this->collectKvPairs($this->extraHeaders),
        body: $bodyDecoded,
        runAs: $this->runAs,
        customToken: $this->customToken,
        dryRun: $this->dryRun,
        actor: auth('superadmin')->user(),
        targetDomain: app(TargetTenantResolver::class)->currentDomain(),
    );

    $this->responseStatus = $result->status;
    $this->responseDurationMs = $result->durationMs;
    $this->responseHeaders = $result->headers;
    $this->responseBody = $result->body;
    $this->responseError = $result->error;
}
```

Replace the `curl` computed property:

```php
#[Computed]
public function curl(): string
{
    $endpoint = ApiEndpoint::findOrFail($this->endpointId);

    $url = 'https://'.app(TargetTenantResolver::class)->currentDomain()
        .'/'.$this->substituteUri($endpoint->uri);

    $query = $this->collectKvPairs($this->queryParams);
    if ($query) {
        $url .= '?'.http_build_query($query);
    }

    $headers = array_merge(
        ['Accept' => 'application/json'],
        $this->collectKvPairs($this->extraHeaders),
    );

    if ($this->runAs !== 'anonymous') {
        $headers['Authorization'] = 'Bearer <token>';
    }

    if ($this->dryRun) {
        $headers['X-Tester-Dry-Run'] = '1';
    }

    return CurlExporter::build(
        $endpoint,
        $url,
        $headers,
        $this->body !== '' ? $this->body : null,
    );
}
```

- [ ] **Step 4: Update the auth-info card in the view to use resolver**

Modify `resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php` line 20:

Find:
```blade
<span class="font-mono">{{ config('platform.api_tester.target_tenant_domain') }}</span>
```

Replace with:
```blade
<span class="font-mono">{{ app(\App\Services\Superadmin\ApiTester\TargetTenantResolver::class)->currentDomain() }}</span>
```

- [ ] **Step 5: Run all TryItTab tests to verify**

Run: `php artisan test --filter=TryItTabTest`
Expected: PASS, all existing + 2 new tests.

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Superadmin/System/Apis/Tabs/TryItTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php \
        tests/Feature/Superadmin/Apis/TryItTabTest.php
git commit -m "feat(api-tester): TryItTab routes via TargetTenantResolver"
```

---

## Task 6: `TokensTab` — seed action + resolver

**Files:**
- Modify: `app/Livewire/Superadmin/System/Apis/Tabs/TokensTab.php`
- Modify: `resources/views/livewire/superadmin/system/apis/tabs/tokens-tab.blade.php`
- Test: `tests/Feature/Superadmin/Apis/TokensTabTest.php` (create)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/TokensTabTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\TokensTab;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TokensTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_action_seeds_credentials_for_picked_tenant(): void
    {
        [$admin, $tenant] = $this->signInWithPreferredTenant('tok-seed', 'tok-seed.test', 'tok-seed');

        Livewire::test(TokensTab::class)
            ->call('seed')
            ->assertDispatched('toast');

        $this->assertSame(3, TenantTestCredential::where('tenant_id', $tenant->id)->count());
    }

    public function test_render_uses_resolver_tenant_not_config(): void
    {
        [$admin, $tenant] = $this->signInWithPreferredTenant('tok-render', 'tok-render.test', 'tok-render');

        TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Staff',
            'username' => 'tester-staff@tok-render.test',
            'token_encrypted' => 'fake-token-value',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        Livewire::test(TokensTab::class)
            ->assertSee('tok-render.test')
            ->assertSee('Staff');
    }

    private function signInWithPreferredTenant(string $id, string $domain, string $slug): array
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $slug,
            'status' => 'active',
            'is_system' => true,
        ]);
        $tenant->domains()->create(['domain' => $domain]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        return [$admin, $tenant];
    }
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=TokensTabTest`
Expected: FAIL on `Method seed does not exist` for the first test.

- [ ] **Step 3: Update `TokensTab`**

Replace `app/Livewire/Superadmin/System/Apis/Tabs/TokensTab.php`:

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\On;
use Livewire\Component;

class TokensTab extends Component
{
    public bool $rotating = false;

    public bool $seeding = false;

    #[On('tenant-changed')]
    public function refreshOnTenantChange(): void
    {
        // No state to reset; render() reads via resolver each time.
    }

    public function seed(TesterCredentialSeeder $seeder, TargetTenantResolver $resolver): void
    {
        $this->seeding = true;
        try {
            $tenant = $resolver->current();
            $count = $seeder->seedFor($tenant);
            $this->dispatch('toast', type: 'success', message: "Seeded {$count} tester users for {$tenant->name}.");
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Seed failed: '.$e->getMessage());
        } finally {
            $this->seeding = false;
        }
    }

    public function rotate(TargetTenantResolver $resolver): void
    {
        $this->rotating = true;

        try {
            Artisan::call('apis:rotate-test-credentials', [
                '--tenant' => $resolver->currentDomain(),
            ]);
            $this->dispatch('toast', type: 'success', message: 'Tester credentials rotated.');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Rotation failed: '.$e->getMessage());
        } finally {
            $this->rotating = false;
        }
    }

    public function render(TargetTenantResolver $resolver): View
    {
        $tenant = $resolver->current();
        $domain = $resolver->primaryDomainFor($tenant);

        $credentials = TenantTestCredential::where('tenant_id', $tenant->id)
            ->orderBy('label')
            ->get();

        return view('livewire.superadmin.system.apis.tabs.tokens-tab', [
            'credentials' => $credentials,
            'tenant' => $tenant,
            'domain' => $domain,
        ]);
    }
}
```

- [ ] **Step 4: Update the Tokens tab view**

Replace the entire contents of `resources/views/livewire/superadmin/system/apis/tabs/tokens-tab.blade.php`:

```blade
<div class="space-y-6">
    {{-- Header --}}
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-white">Bearer tokens</h2>
            <p class="mt-1 text-sm text-gray-400">
                Test credentials for
                <code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-xs text-gray-300">{{ $domain }}</code>
                <span class="text-gray-500">({{ $tenant->name }}{{ $tenant->is_system ? ' · sandbox' : '' }})</span>.
                Use these in Postman, curl, or any external client. Each token is a Sanctum personal access token bound to a tenant user.
            </p>
        </div>
        <div class="flex items-center gap-2">
            @if ($credentials->isNotEmpty())
                <button type="button"
                        wire:click="rotate"
                        wire:loading.attr="disabled"
                        wire:target="rotate"
                        class="inline-flex items-center gap-2 rounded-md border border-amber-700 bg-amber-600/10 px-3 py-1.5 text-sm font-medium text-amber-300 transition hover:bg-amber-600/20 disabled:opacity-50"
                        onclick="return confirm('Revoke all current tokens for {{ $domain }} testers and mint fresh ones? Anyone holding the old tokens will need to re-copy.');">
                    <i class="ph ph-arrows-clockwise" wire:loading.remove wire:target="rotate"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="rotate"></i>
                    <span wire:loading.remove wire:target="rotate">Rotate all tokens</span>
                    <span wire:loading wire:target="rotate">Rotating…</span>
                </button>
            @endif
        </div>
    </header>

    {{-- Empty state: no credentials → offer seed --}}
    @if ($credentials->isEmpty())
        <div class="rounded-lg border border-indigo-800 bg-indigo-900/20 p-5 text-sm text-indigo-100">
            <p class="font-medium text-white">No tester credentials for {{ $tenant->name }}.</p>
            <p class="mt-1 text-indigo-200/80">
                Seeding creates three test users (Superadmin, Staff, Member) in
                <code class="rounded bg-black/40 px-1 py-0.5 font-mono text-xs">{{ $domain }}</code>
                and mints Sanctum tokens for each.
                @if (! $tenant->is_system)
                    <span class="mt-2 block rounded border border-amber-700 bg-amber-900/20 p-2 text-amber-200">
                        <i class="ph ph-warning"></i>
                        This is a real tenant — seeding will create real user rows in its database.
                    </span>
                @endif
            </p>
            <div class="mt-4">
                <button type="button"
                        wire:click="seed"
                        wire:loading.attr="disabled"
                        wire:target="seed"
                        class="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-50"
                        @if (! $tenant->is_system)
                            onclick="return confirm('Seed 3 tester users into {{ $tenant->name }} ({{ $domain }})? This is a real tenant.');"
                        @endif>
                    <i class="ph ph-seed" wire:loading.remove wire:target="seed"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="seed"></i>
                    <span wire:loading.remove wire:target="seed">Seed tester users</span>
                    <span wire:loading wire:target="seed">Seeding…</span>
                </button>
            </div>
        </div>
    @else
        {{-- Credentials grid --}}
        <div class="grid gap-3 lg:grid-cols-3">
            @foreach ($credentials as $cred)
                @php
                    $colorMap = [
                        'Superadmin' => ['border' => 'border-rose-700', 'bg' => 'bg-rose-900/20', 'text' => 'text-rose-300', 'pill' => 'bg-rose-500/15 text-rose-300'],
                        'Staff'      => ['border' => 'border-sky-700',  'bg' => 'bg-sky-900/20',  'text' => 'text-sky-300',  'pill' => 'bg-sky-500/15 text-sky-300'],
                        'Member'     => ['border' => 'border-emerald-700', 'bg' => 'bg-emerald-900/20', 'text' => 'text-emerald-300', 'pill' => 'bg-emerald-500/15 text-emerald-300'],
                    ];
                    $c = $colorMap[$cred->label] ?? ['border' => 'border-gray-700', 'bg' => 'bg-gray-900', 'text' => 'text-gray-200', 'pill' => 'bg-gray-700 text-gray-200'];
                    $token = $cred->token_encrypted;
                    $masked = strlen($token) > 12
                        ? substr($token, 0, 6).'…'.substr($token, -4)
                        : '****';
                @endphp
                <article class="flex flex-col gap-3 rounded-lg border {{ $c['border'] }} {{ $c['bg'] }} p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $c['pill'] }}">
                                <i class="ph ph-user-circle"></i>
                                {{ $cred->label }}
                            </span>
                            <p class="mt-2 break-all font-mono text-xs text-gray-400">{{ $cred->username }}</p>
                        </div>
                        @if ($cred->is_default)
                            <span class="rounded-full border border-indigo-700 bg-indigo-500/10 px-2 py-0.5 text-[10px] font-medium uppercase text-indigo-300">
                                Default
                            </span>
                        @endif
                    </div>

                    <div class="rounded-md border border-gray-800 bg-black/50 p-2 font-mono text-xs text-gray-400">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] uppercase tracking-wide text-gray-500">Token</span>
                            <span class="text-gray-600">{{ strlen($token) }} chars</span>
                        </div>
                        <div class="mt-1 break-all text-gray-300">{{ $masked }}</div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-copy-button :text="'Bearer '.$token" label="Copy bearer" variant="solid" />
                        <x-copy-button :text="$token" label="Token only" variant="outline" />
                        <x-copy-button :text="'Authorization: Bearer '.$token" label="Header line" variant="ghost" />
                    </div>

                    <footer class="flex items-center justify-between border-t border-gray-800 pt-2 text-[11px] text-gray-500">
                        <span>
                            @if ($cred->last_rotated_at)
                                Rotated {{ $cred->last_rotated_at->diffForHumans() }}
                            @else
                                Never rotated
                            @endif
                        </span>
                        <span class="text-gray-600">id #{{ $cred->id }}</span>
                    </footer>
                </article>
            @endforeach
        </div>

        <section class="rounded-lg border border-gray-800 bg-gray-950/50 p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400">Quick use</h3>
            <p class="mt-2 text-sm text-gray-400">
                Pick a token above, then point any tool at <code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-xs text-gray-300">https://{{ $domain }}</code>:
            </p>
            <pre class="mt-3 overflow-x-auto rounded bg-black/40 p-3 font-mono text-xs text-gray-300"><code>curl -H "Accept: application/json" \
     -H "Authorization: Bearer &lt;token&gt;" \
     https://{{ $domain }}/api/v1/auth/me</code></pre>
        </section>
    @endif
</div>
```

- [ ] **Step 5: Run all TokensTab tests**

Run: `php artisan test --filter=TokensTabTest`
Expected: PASS, 2 tests.

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Superadmin/System/Apis/Tabs/TokensTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/tokens-tab.blade.php \
        tests/Feature/Superadmin/Apis/TokensTabTest.php
git commit -m "feat(api-tester): TokensTab uses resolver and exposes seed action"
```

---

## Task 7: `ApisPage` — tenant picker + setTenant + header rotate

**Files:**
- Modify: `app/Livewire/Superadmin/System/Apis/ApisPage.php`
- Modify: `resources/views/livewire/superadmin/system/apis/apis-page.blade.php`
- Test: `tests/Feature/Superadmin/Apis/ApisPageTest.php` (create)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/ApisPageTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\ApisPage;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApisPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_tenant_persists_preference(): void
    {
        [$admin, $current] = $this->signedIn('first', 'first.test', isSystem: true);
        $other = Tenant::create([
            'id' => 'second',
            'name' => 'Second',
            'slug' => 'second',
            'status' => 'active',
            'is_system' => true,
        ]);
        $other->domains()->create(['domain' => 'second.test']);

        Livewire::test(ApisPage::class)
            ->call('setTenant', $other->id);

        $this->assertSame($other->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_bearer_tokens_uses_resolved_tenant(): void
    {
        [$admin, $tenant] = $this->signedIn('strip-tenant', 'strip.test', isSystem: true);

        \App\Models\TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Staff',
            'username' => 'tester-staff@strip.test',
            'token_encrypted' => 'tok-12345',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        Livewire::test(ApisPage::class)
            ->assertSee('Staff')
            ->assertSee('strip.test');
    }

    public function test_rotate_from_header_dispatches_toast(): void
    {
        [$admin, $tenant] = $this->signedIn('rot', 'rot.test', isSystem: true);

        Livewire::test(ApisPage::class)
            ->call('rotateFromHeader')
            ->assertDispatched('toast');
    }

    private function signedIn(string $id, string $domain, bool $isSystem): array
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $id,
            'status' => 'active',
            'is_system' => $isSystem,
        ]);
        $tenant->domains()->create(['domain' => $domain]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        return [$admin, $tenant];
    }
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=ApisPageTest`
Expected: FAIL on `Method setTenant does not exist`.

- [ ] **Step 3: Update `ApisPage`**

Replace `app/Livewire/Superadmin/System/Apis/ApisPage.php`:

```php
<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class ApisPage extends Component
{
    #[Url(as: 'endpoint')]
    public ?int $endpointId = null;

    #[Url(as: 'tab')]
    public string $tab = 'docs';

    #[On('endpoint-selected')]
    public function selectEndpoint(int $id): void
    {
        $this->endpointId = $id;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['docs', 'try', 'history', 'fixtures', 'tokens'], true)
            ? $tab
            : 'docs';
    }

    public function setTenant(string $tenantId, TargetTenantResolver $resolver): void
    {
        $tenant = Tenant::findOrFail($tenantId);
        $resolver->setForActor(auth('superadmin')->user(), $tenant);
        $this->dispatch('tenant-changed');
        $this->dispatch('toast', type: 'success', message: 'Switched to '.$tenant->name);
    }

    public function rotateFromHeader(TargetTenantResolver $resolver): void
    {
        try {
            Artisan::call('apis:rotate-test-credentials', [
                '--tenant' => $resolver->currentDomain(),
            ]);
            $this->dispatch('toast', type: 'success', message: 'Tokens rotated.');
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: 'Rotation failed: '.$e->getMessage());
        }
    }

    /**
     * @return Collection<int, array{id:int, label:string, username:string, token:string, last_rotated_at:?\Illuminate\Support\Carbon}>
     */
    public function bearerTokens(TargetTenantResolver $resolver): Collection
    {
        try {
            $tenant = $resolver->current();
        } catch (\RuntimeException) {
            return collect();
        }

        return TenantTestCredential::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('label')
            ->get()
            ->map(fn (TenantTestCredential $cred) => [
                'id' => $cred->id,
                'label' => $cred->label,
                'username' => $cred->username,
                'token' => $cred->token_encrypted,
                'last_rotated_at' => $cred->last_rotated_at,
            ]);
    }

    public function render(TargetTenantResolver $resolver): View
    {
        $selectedEndpoint = $this->endpointId
            ? ApiEndpoint::find($this->endpointId)
            : null;

        try {
            $currentTenant = $resolver->current();
            $targetDomain = $resolver->primaryDomainFor($currentTenant);
        } catch (\RuntimeException) {
            $currentTenant = null;
            $targetDomain = null;
        }

        return view('livewire.superadmin.system.apis.apis-page', [
            'selectedEndpoint' => $selectedEndpoint,
            'bearerTokens' => $this->bearerTokens($resolver),
            'currentTenant' => $currentTenant,
            'targetDomain' => $targetDomain,
            'availableTenants' => $resolver->listAvailable(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'API Tester',
        ]);
    }
}
```

- [ ] **Step 4: Update the page view**

Replace `resources/views/livewire/superadmin/system/apis/apis-page.blade.php`:

```blade
<div class="flex h-[calc(100vh-65px-3rem)] flex-col overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
    <h1 class="sr-only">API Tester</h1>

    {{-- Header strip: tenant picker + bearer-token pills + rotate --}}
    <header class="flex flex-shrink-0 flex-wrap items-center gap-3 border-b border-gray-800 bg-gray-950/80 px-4 py-2.5">
        {{-- Tenant picker --}}
        @if ($currentTenant)
            <div class="flex items-center gap-2"
                 x-data="{
                    confirmSwitch(event) {
                        const opt = event.target.options[event.target.selectedIndex];
                        const sandbox = opt.dataset.sandbox === '1';
                        if (! sandbox) {
                            const ok = confirm('Switch API Tester to ' + opt.dataset.name + ' (' + opt.dataset.domain + ')? This is a real tenant — Try-It runs will hit its live database.');
                            if (! ok) { event.target.value = '{{ $currentTenant->id }}'; return; }
                        }
                        $wire.setTenant(event.target.value);
                    }
                 }">
                <label for="api-tester-tenant" class="flex items-center gap-1 text-xs font-medium uppercase tracking-wide text-gray-500">
                    <i class="ph ph-buildings text-base text-indigo-400"></i>
                    Tenant
                </label>
                <select id="api-tester-tenant"
                        @change="confirmSwitch($event)"
                        class="rounded-md border border-gray-700 bg-gray-900 px-2 py-1 text-xs text-gray-100 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    @foreach ($availableTenants as $t)
                        <option value="{{ $t->id }}"
                                data-name="{{ $t->name }}"
                                data-domain="{{ $t->domains->first()?->domain }}"
                                data-sandbox="{{ $t->is_system ? '1' : '0' }}"
                                @selected($t->id === $currentTenant->id)>
                            {{ $t->name }} — {{ $t->domains->first()?->domain }}{{ $t->is_system ? ' · sandbox' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
        @else
            <div class="text-xs text-amber-300">
                <i class="ph ph-warning"></i>
                No tenants — provision one in Tenants → Create.
            </div>
        @endif

        <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wide text-gray-500">
            <i class="ph ph-key text-base text-amber-400"></i>
            Bearer tokens
        </div>

        <div class="flex flex-1 flex-wrap items-center gap-2">
            @forelse ($bearerTokens as $tok)
                <div class="group inline-flex items-center gap-1 rounded-full border border-gray-700 bg-gray-900 px-1 pr-1 pl-2 text-xs"
                     title="{{ $tok['username'] }}{{ $tok['last_rotated_at'] ? ' · rotated '.$tok['last_rotated_at']->diffForHumans() : '' }}">
                    @php
                        $colorMap = [
                            'Superadmin' => 'text-rose-300',
                            'Staff'      => 'text-sky-300',
                            'Member'     => 'text-emerald-300',
                        ];
                        $labelClass = $colorMap[$tok['label']] ?? 'text-gray-200';
                    @endphp
                    <span class="font-semibold {{ $labelClass }}">{{ $tok['label'] }}</span>
                    <x-copy-button :text="'Bearer '.$tok['token']" label="Copy bearer" :show-label="false" />
                </div>
            @empty
                @if ($currentTenant)
                    <span class="text-xs text-gray-500">
                        No credentials for {{ $currentTenant->name }}.
                        <button type="button"
                                wire:click="setTab('tokens')"
                                class="ml-1 rounded border border-indigo-700 px-2 py-0.5 text-indigo-300 hover:bg-indigo-700/20">
                            Seed tester users
                        </button>
                    </span>
                @endif
            @endforelse
        </div>

        <div class="flex items-center gap-1">
            @if ($bearerTokens->isNotEmpty())
                <button type="button"
                        wire:click="rotateFromHeader"
                        wire:loading.attr="disabled"
                        wire:target="rotateFromHeader"
                        onclick="return confirm('Rotate all tokens for {{ $targetDomain }}? Anyone holding the old tokens will need to re-copy.');"
                        class="inline-flex items-center gap-1 rounded-md border border-amber-700 px-2 py-1 text-xs text-amber-300 transition hover:bg-amber-700/10 disabled:opacity-50"
                        title="Rotate tokens">
                    <i class="ph ph-arrows-clockwise" wire:loading.remove wire:target="rotateFromHeader"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="rotateFromHeader"></i>
                </button>
                <button type="button"
                        wire:click="setTab('tokens')"
                        class="inline-flex items-center gap-1 rounded-md border border-gray-700 px-2 py-1 text-xs text-gray-300 transition hover:border-indigo-600 hover:bg-indigo-600/10 hover:text-white">
                    <i class="ph ph-list"></i>
                    All tokens
                </button>
            @endif
        </div>
    </header>

    {{-- Main split: tree + workspace --}}
    <div class="flex flex-1 overflow-hidden">
        <aside class="w-[360px] flex-shrink-0 border-r border-gray-800 bg-gray-950">
            <livewire:superadmin.system.apis.endpoint-tree :selected-id="$endpointId" />
        </aside>

        <main class="flex-1 overflow-hidden">
            @if ($selectedEndpoint)
                <livewire:superadmin.system.apis.endpoint-workspace
                    :key="'ws-'.$selectedEndpoint->id"
                    :endpoint-id="$selectedEndpoint->id"
                    :tab="$tab" />
            @elseif ($tab === 'tokens')
                <div class="scrollbar-thin h-full overflow-y-auto p-6">
                    <livewire:superadmin.system.apis.tabs.tokens-tab :key="'standalone-tokens'" />
                </div>
            @else
                <div class="flex h-full items-center justify-center text-gray-500">
                    <div class="text-center">
                        <i class="ph ph-plugs-connected mb-3 block text-4xl text-gray-600"></i>
                        <h2 class="text-lg font-semibold text-gray-200">API Tester</h2>
                        <p class="mt-2 text-sm text-gray-400">Pick an endpoint from the left to view docs and run tests.</p>
                        <button type="button"
                                wire:click="setTab('tokens')"
                                class="mt-4 inline-flex items-center gap-2 rounded-md border border-gray-700 px-3 py-1.5 text-xs text-gray-300 hover:border-indigo-600 hover:text-white">
                            <i class="ph ph-key"></i>
                            Or open Tokens
                        </button>
                    </div>
                </div>
            @endif
        </main>
    </div>
</div>
```

- [ ] **Step 5: Run ApisPage tests**

Run: `php artisan test --filter=ApisPageTest`
Expected: PASS, 3 tests.

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Superadmin/System/Apis/ApisPage.php \
        resources/views/livewire/superadmin/system/apis/apis-page.blade.php \
        tests/Feature/Superadmin/Apis/ApisPageTest.php
git commit -m "feat(api-tester): tenant picker, header rotate, wider list"
```

---

## Task 8: Swagger-style Docs tab

**Files:**
- Modify: `app/Livewire/Superadmin/System/Apis/Tabs/DocsTab.php`
- Modify: `resources/views/livewire/superadmin/system/apis/tabs/docs-tab.blade.php`
- Test: `tests/Feature/Superadmin/Apis/DocsTabSchemaTreeTest.php` (create)

- [ ] **Step 1: Write the failing test for the schema-tree helper**

Create `tests/Feature/Superadmin/Apis/DocsTabSchemaTreeTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\DocsTab;
use App\Models\ApiEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocsTabSchemaTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_flat_rules_build_single_level_tree(): void
    {
        $endpoint = $this->endpointWith([
            'title' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('title', $tree);
        $this->assertArrayHasKey('price', $tree);
        $this->assertSame(['required', 'string', 'max:120'], $tree['title']['_rules']);
        $this->assertSame([], $tree['title']['_children']);
    }

    public function test_dotted_rules_build_nested_tree(): void
    {
        $endpoint = $this->endpointWith([
            'contact.email' => ['required', 'email'],
            'contact.phone' => ['required', 'string'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('contact', $tree);
        $this->assertNull($tree['contact']['_rules']);
        $this->assertArrayHasKey('email', $tree['contact']['_children']);
        $this->assertArrayHasKey('phone', $tree['contact']['_children']);
    }

    public function test_wildcard_rules_render_as_array_segments(): void
    {
        $endpoint = $this->endpointWith([
            'documents' => ['array'],
            'documents.*.code' => ['required', 'string'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('documents', $tree);
        $this->assertArrayHasKey('*', $tree['documents']['_children']);
        $this->assertArrayHasKey('code', $tree['documents']['_children']['*']['_children']);
    }

    private function endpointWith(array $rules): ApiEndpoint
    {
        return ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'request_rules' => $rules,
            'last_synced_at' => now(),
        ]);
    }

    private function invokeBuildSchemaTree(ApiEndpoint $endpoint, array $rules): array
    {
        $component = new DocsTab();
        $component->mount($endpoint->id);
        $method = new \ReflectionMethod($component, 'buildSchemaTree');
        $method->setAccessible(true);
        return $method->invoke($component, $rules);
    }
}
```

- [ ] **Step 2: Run to verify it fails**

Run: `php artisan test --filter=DocsTabSchemaTreeTest`
Expected: FAIL with `Method buildSchemaTree does not exist`.

- [ ] **Step 3: Update `DocsTab` to add the helper and pass tree to the view**

Replace `app/Livewire/Superadmin/System/Apis/Tabs/DocsTab.php`:

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpoint;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DocsTab extends Component
{
    public int $endpointId;

    public bool $editing = false;

    public string $draft = '';

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function toggleEdit(): void
    {
        $this->editing = ! $this->editing;
        if ($this->editing) {
            $this->draft = (string) ApiEndpoint::find($this->endpointId)?->description;
        }
    }

    public function save(): void
    {
        ApiEndpoint::where('id', $this->endpointId)->update([
            'description' => $this->draft,
        ]);
        $this->editing = false;
        $this->dispatch('toast', type: 'success', message: 'Description saved.');
    }

    /**
     * @param array<string, mixed> $rules
     * @return array<string, array{_rules: ?list<string>, _children: array}>
     */
    protected function buildSchemaTree(array $rules): array
    {
        $tree = [];
        foreach ($rules as $field => $ruleList) {
            $segments = explode('.', (string) $field);
            $cursor = &$tree;
            foreach ($segments as $i => $seg) {
                if (! isset($cursor[$seg])) {
                    $cursor[$seg] = ['_rules' => null, '_children' => []];
                }
                if ($i === count($segments) - 1) {
                    $cursor[$seg]['_rules'] = $this->normalizeRules($ruleList);
                }
                $cursor = &$cursor[$seg]['_children'];
            }
            unset($cursor);
        }
        return $tree;
    }

    /** @return list<string> */
    private function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }
        if (! is_array($rules)) {
            return [];
        }
        return array_values(array_filter(
            array_map(fn ($r) => is_string($r) ? $r : (is_scalar($r) ? (string) $r : null), $rules),
            fn ($r) => $r !== null && $r !== '',
        ));
    }

    public function render(): View
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $allFixtures = $endpoint->fixtures()->orderBy('response_status')->get();
        $fixturesByStatus = $allFixtures->groupBy('response_status');

        return view('livewire.superadmin.system.apis.tabs.docs-tab', [
            'endpoint' => $endpoint,
            'schemaTree' => $this->buildSchemaTree($endpoint->request_rules ?? []),
            'fixturesByStatus' => $fixturesByStatus,
        ]);
    }
}
```

- [ ] **Step 4: Rewrite the Docs tab view**

Replace `resources/views/livewire/superadmin/system/apis/tabs/docs-tab.blade.php`:

```blade
@php
    $card = 'rounded-lg border border-gray-800 bg-gray-950/50';
    $cardHead = 'flex items-center justify-between border-b border-gray-800 px-4 py-2.5 text-sm font-semibold text-gray-100';
    $cardBody = 'px-4 py-3';

    $renderSchemaNode = function ($name, $node, $level) use (&$renderSchemaNode) {
        $rules = $node['_rules'] ?? null;
        $children = $node['_children'] ?? [];
        $rulesArr = $rules ?? [];
        $required = in_array('required', $rulesArr, true);
        $typeRule = collect($rulesArr)->first(fn ($r) => in_array($r, ['string', 'integer', 'numeric', 'boolean', 'array', 'date', 'email', 'url', 'uuid', 'file', 'image'], true));
        $type = $name === '*' ? 'item' : ($typeRule ?: (empty($children) ? '—' : 'object'));
        $displayName = $name === '*' ? '[]' : $name;
        $isArrayItem = $name === '*';
        $isArrayParent = isset($children['*']);
        ?>
        <div class="border-l border-gray-800 pl-3 @if ($required) border-rose-700/60 @endif" style="margin-left: {{ $level * 12 }}px">
            <div class="flex flex-wrap items-baseline gap-2 py-1.5">
                <code class="font-mono text-sm text-gray-100">{{ $displayName }}{{ $isArrayParent && $name !== '*' ? '[]' : '' }}</code>
                <span class="rounded bg-gray-800 px-1.5 py-0.5 font-mono text-[10px] text-gray-300">{{ $type }}</span>
                @if ($required)
                    <span class="rounded bg-rose-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-rose-300">required</span>
                @endif
                @foreach (array_diff($rulesArr, ['required', $typeRule]) as $r)
                    @if ($r)
                        <span class="rounded bg-gray-800/60 px-1.5 py-0.5 font-mono text-[10px] text-gray-400">{{ $r }}</span>
                    @endif
                @endforeach
            </div>
        </div>
        <?php
        foreach ($children as $childName => $childNode) {
            $renderSchemaNode($childName, $childNode, $level + 1);
        }
    };
@endphp

<div class="space-y-4 text-gray-200">
    {{-- Endpoint title --}}
    <div class="flex flex-wrap items-center gap-3 px-1">
        <span @class([
            'rounded px-2 py-1 text-xs font-bold',
            'bg-blue-500/15 text-blue-300' => $endpoint->method === 'GET',
            'bg-emerald-500/15 text-emerald-300' => $endpoint->method === 'POST',
            'bg-amber-500/15 text-amber-300' => in_array($endpoint->method, ['PUT', 'PATCH'], true),
            'bg-rose-500/15 text-rose-300' => $endpoint->method === 'DELETE',
            'bg-gray-700/40 text-gray-300' => ! in_array($endpoint->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
        ])>{{ $endpoint->method }}</span>
        <code class="font-mono text-base text-gray-100">{{ $endpoint->uri }}</code>
        @if ($endpoint->auth_required)
            <span class="inline-flex items-center gap-1 rounded bg-indigo-500/15 px-2 py-0.5 text-[10px] font-semibold text-indigo-300">
                <i class="ph ph-lock-key text-[10px]"></i>
                Auth required
            </span>
        @else
            <span class="inline-flex items-center gap-1 rounded bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">
                <i class="ph ph-lock-open text-[10px]"></i>
                Public
            </span>
        @endif
        @if ($endpoint->tag)
            <span class="rounded bg-gray-800 px-2 py-0.5 font-mono text-[10px] text-gray-400">{{ $endpoint->tag }}</span>
        @endif
    </div>

    {{-- Description --}}
    <details class="{{ $card }}" open>
        <summary class="{{ $cardHead }} cursor-pointer">
            <span class="flex items-center gap-2">
                <i class="ph ph-text-align-left text-base text-gray-400"></i>
                Description
            </span>
            <button type="button"
                    wire:click.stop="toggleEdit"
                    class="inline-flex items-center gap-1 rounded border border-gray-700 px-2 py-1 text-xs text-gray-300 transition hover:border-indigo-500 hover:text-indigo-300">
                <i @class(['ph text-sm', 'ph-x' => $editing, 'ph-pencil-simple' => ! $editing])></i>
                {{ $editing ? 'Cancel' : 'Edit' }}
            </button>
        </summary>
        <div class="{{ $cardBody }}">
            @if ($editing)
                <textarea wire:model="draft"
                          rows="10"
                          class="w-full rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-sm text-gray-100 placeholder-gray-500 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                          placeholder="Markdown describing what this endpoint does..."></textarea>
                <div class="mt-2 flex items-center gap-2">
                    <button type="button"
                            wire:click="save"
                            class="inline-flex items-center gap-1.5 rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500">
                        <i class="ph ph-floppy-disk text-sm"></i>
                        Save
                    </button>
                    <span class="text-[10px] text-gray-500">Markdown supported</span>
                </div>
            @else
                <div class="prose prose-sm prose-invert max-w-3xl text-gray-300 prose-headings:text-gray-100 prose-headings:font-semibold prose-p:text-gray-300 prose-p:leading-relaxed prose-code:bg-gray-900 prose-code:text-gray-200 prose-code:rounded prose-code:px-1 prose-code:py-0.5 prose-code:font-mono prose-code:text-xs prose-code:before:hidden prose-code:after:hidden prose-pre:bg-gray-950 prose-pre:border prose-pre:border-gray-800 prose-a:text-indigo-400">
                    {!! \Illuminate\Support\Str::markdown($endpoint->description ?: '_No description yet. Click Edit to author one._') !!}
                </div>
            @endif
        </div>
    </details>

    {{-- Parameters --}}
    @if (! empty($endpoint->path_params))
        <details class="{{ $card }}" open>
            <summary class="{{ $cardHead }} cursor-pointer">
                <span class="flex items-center gap-2">
                    <i class="ph ph-link-simple text-base text-gray-400"></i>
                    Path parameters
                </span>
                <span class="text-[10px] text-gray-500">{{ count($endpoint->path_params) }}</span>
            </summary>
            <div class="{{ $cardBody }}">
                <div class="overflow-hidden rounded-md border border-gray-800">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-900/50 text-left text-[10px] uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-3 py-2">Name</th>
                                <th class="px-3 py-2">Type</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-800">
                            @foreach ($endpoint->path_params as $p)
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-100">{{ $p['name'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-400">{{ $p['type'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    @endif

    {{-- Request body schema --}}
    @if (! empty($schemaTree))
        <details class="{{ $card }}" open>
            <summary class="{{ $cardHead }} cursor-pointer">
                <span class="flex items-center gap-2">
                    <i class="ph ph-brackets-curly text-base text-gray-400"></i>
                    Request body
                </span>
                <span class="text-[10px] text-gray-500">{{ count($schemaTree) }} top-level fields</span>
            </summary>
            <div class="{{ $cardBody }}">
                @foreach ($schemaTree as $name => $node)
                    {{ $renderSchemaNode($name, $node, 0) }}
                @endforeach
            </div>
        </details>
    @endif

    {{-- Responses --}}
    @if ($fixturesByStatus->isNotEmpty())
        <section class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <span class="flex items-center gap-2">
                    <i class="ph ph-arrow-bend-down-right text-base text-gray-400"></i>
                    Responses
                </span>
                <span class="text-[10px] text-gray-500">{{ $fixturesByStatus->count() }} status code{{ $fixturesByStatus->count() === 1 ? '' : 's' }}</span>
            </div>
            <div class="{{ $cardBody }} space-y-2">
                @foreach ($fixturesByStatus as $status => $fixtures)
                    @php($isSuccess = $status >= 200 && $status < 300)
                    <details @if ($isSuccess) open @endif class="overflow-hidden rounded-md border border-gray-800">
                        <summary class="flex cursor-pointer items-center gap-2 bg-gray-900/40 px-3 py-2 text-sm hover:bg-gray-900">
                            <span @class([
                                'rounded px-1.5 py-0.5 text-[10px] font-bold',
                                'bg-emerald-500/15 text-emerald-300' => $isSuccess,
                                'bg-blue-500/15 text-blue-300' => $status >= 300 && $status < 400,
                                'bg-amber-500/15 text-amber-300' => $status >= 400 && $status < 500,
                                'bg-rose-500/15 text-rose-300' => $status >= 500,
                            ])>{{ $status }}</span>
                            <span class="font-mono text-xs text-gray-300">{{ $fixtures->first()->name }}</span>
                            @if ($fixtures->count() > 1)
                                <span class="text-[10px] text-gray-500">+{{ $fixtures->count() - 1 }} more</span>
                            @endif
                        </summary>
                        @foreach ($fixtures as $fx)
                            <div class="border-t border-gray-800">
                                <div class="flex items-center justify-between bg-gray-950 px-3 py-1.5 text-[10px] text-gray-500">
                                    <span class="font-mono">{{ $fx->name }}</span>
                                    <x-copy-button :text="$fx->response_body" label="Copy" variant="ghost" />
                                </div>
                                <pre class="scrollbar-thin max-h-96 overflow-auto bg-gray-950 p-3 text-xs text-gray-100"><code>{{ json_encode(json_decode($fx->response_body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $fx->response_body }}</code></pre>
                            </div>
                        @endforeach
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Switch-to-Try-It footer --}}
    <div class="flex justify-end">
        <button type="button"
                wire:click="$parent.setTab('try')"
                class="inline-flex items-center gap-2 rounded-md border border-indigo-700 bg-indigo-600/10 px-3 py-1.5 text-sm text-indigo-300 transition hover:bg-indigo-600/20">
            <i class="ph ph-paper-plane-tilt"></i>
            Try it
        </button>
    </div>
</div>
```

- [ ] **Step 5: Run the schema-tree test**

Run: `php artisan test --filter=DocsTabSchemaTreeTest`
Expected: PASS, 3 tests.

- [ ] **Step 6: Commit**

```bash
git add app/Livewire/Superadmin/System/Apis/Tabs/DocsTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/docs-tab.blade.php \
        tests/Feature/Superadmin/Apis/DocsTabSchemaTreeTest.php
git commit -m "feat(api-tester): Swagger-style Docs tab with schema tree"
```

---

## Task 9: Thin scrollbar utility + apply to inner panes

**Files:**
- Modify: `resources/css/app.css`
- Modify: `resources/views/livewire/superadmin/system/apis/endpoint-tree.blade.php`
- Modify: `resources/views/livewire/superadmin/system/apis/endpoint-workspace.blade.php`
- Modify: `resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php`

- [ ] **Step 1: Add the scrollbar utility to CSS**

Modify `resources/css/app.css`. Append inside the existing `@layer utilities {` block (at line ~205) or create a new utilities layer at the end of the file:

```css
@layer utilities {
    .scrollbar-thin {
        scrollbar-width: thin;
        scrollbar-color: rgb(75 85 99) transparent;
    }
    .scrollbar-thin::-webkit-scrollbar {
        width: 2px;
        height: 2px;
    }
    .scrollbar-thin::-webkit-scrollbar-track {
        background: transparent;
    }
    .scrollbar-thin::-webkit-scrollbar-thumb {
        background-color: rgb(75 85 99);
        border-radius: 9999px;
    }
    .scrollbar-thin::-webkit-scrollbar-thumb:hover {
        background-color: rgb(107 114 128);
    }
}
```

If the utilities block already exists, add only the rules above; do not duplicate the `@layer utilities {` wrapper.

- [ ] **Step 2: Apply `scrollbar-thin` to the endpoint tree**

Modify `resources/views/livewire/superadmin/system/apis/endpoint-tree.blade.php` line 14:

Find:
```blade
<div class="flex-1 overflow-y-auto">
```

Replace with:
```blade
<div class="scrollbar-thin flex-1 overflow-y-auto">
```

- [ ] **Step 3: Apply `scrollbar-thin` to the workspace scroller**

Read `resources/views/livewire/superadmin/system/apis/endpoint-workspace.blade.php` first to confirm line 65 still matches.

Find:
```blade
<div class="flex-1 overflow-y-auto p-6">
```

Replace with:
```blade
<div class="scrollbar-thin flex-1 overflow-y-auto p-6">
```

- [ ] **Step 4: Apply `scrollbar-thin` to the long response panes in Try It**

Modify `resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php`:

For both `<pre class="max-h-[32rem] overflow-auto …">` occurrences (the body and raw response previews — lines ~240, ~257), prepend `scrollbar-thin`:

```blade
<pre class="scrollbar-thin max-h-[32rem] overflow-auto whitespace-pre-wrap break-words rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-xs leading-relaxed text-gray-100">
```

Apply to both panes.

- [ ] **Step 5: Rebuild assets locally to verify**

Run: `npm run build`
Expected: Vite build completes without error. Confirm `public/build/assets/app-*.css` contains the `.scrollbar-thin` class:

```bash
grep -c "scrollbar-thin" public/build/assets/app-*.css
```

Expected: ≥ 1.

- [ ] **Step 6: Commit**

```bash
git add resources/css/app.css \
        resources/views/livewire/superadmin/system/apis/endpoint-tree.blade.php \
        resources/views/livewire/superadmin/system/apis/endpoint-workspace.blade.php \
        resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php
git commit -m "feat(api-tester): thin scrollbar utility on inner panes"
```

---

## Task 10: End-to-end smoke and full suite

**Files:** none — verification only.

- [ ] **Step 1: Run the full superadmin API tester test suite**

Run: `php artisan test --filter='Superadmin/Apis'`
Expected: All tests green, including the existing `ApiTesterTestTenantSeederTest`, `RotateTestCredentialsCommandTest`, `RouteIntrospectorTest`, plus the new tests added in Tasks 1–8.

- [ ] **Step 2: Run the entire test suite**

Run: `composer test`
Expected: Full suite passes. Any failures outside `Superadmin/Apis` should be unrelated to this work — investigate and decide whether to fix in scope.

- [ ] **Step 3: Smoke test in a local container**

Spin up `composer dev` (or your usual local stack) and navigate to **Superadmin → System → APIs**.

Verify by clicking through:
- The tenant picker shows all active tenants. Sandbox tenants have the `· sandbox` suffix.
- Selecting a non-sandbox tenant fires a `confirm()` dialog. Cancelling reverts the selection.
- Selecting a sandbox tenant updates the picker silently.
- After switching, the bearer-token strip refreshes — pills show the picked tenant's credentials (or the seed CTA if empty).
- The header `⟳` button rotates tokens for the picked tenant and toasts.
- The Tokens tab `[ Seed tester users ]` button creates 3 credentials and toasts.
- Run any endpoint via Try It → confirm the request URL in the response panel and the Equivalent cURL both use the picked tenant's domain.
- The Docs tab shows: endpoint header, description card with edit button, parameters card, schema-tree request body, collapsible response cards by status code.
- The left list is visibly wider (360 px) and the scrollbar on it is 2 px thin.

- [ ] **Step 4: Verify the audit row was written for a seed**

Run a one-off check in tinker:

```bash
php artisan tinker
>>> \App\Models\TenantSecretAudit::where('action', 'tester_credentials_seeded')->latest()->first();
```

Expected: a recent row exists.

- [ ] **Step 5: Sync the deploy seeder mention**

`AGENTS.md` includes a note about running `ApiTesterTestTenantSeeder` + `apis:rotate-test-credentials` in the deploy pipeline. Read that section. If it describes the seeder behavior in detail that's now changed (per-tenant email format vs the old global one), update it. If it just says "run the seeder", no change needed.

- [ ] **Step 6: Final commit if step 5 changed anything**

```bash
git add AGENTS.md
git commit -m "docs(api-tester): note per-tenant email format in deploy seeder"
```

(Skip if no changes were needed.)

- [ ] **Step 7: Done**

Push the branch and open a PR linking back to the spec.

```bash
git push -u origin HEAD
gh pr create --title "API Tester: multi-tenant picker, self-service credentials, Swagger docs" \
   --body "$(cat <<'EOF'
## Summary
- Per-superadmin tenant picker on the API tester header (persisted via `superadmin_users.preferred_api_tester_tenant_id`).
- Self-service seed + rotate of tester credentials for any tenant from the UI; safety confirm for non-sandbox tenants.
- Swagger-style Docs tab with description / parameters / schema-tree / responses cards.
- Endpoint list widened from 288 → 360 px; 2 px thin scrollbar utility applied to inner panes.

## Spec
- docs/superpowers/specs/2026-05-12-api-tester-multi-tenant-and-docs-polish-design.md

## Test plan
- [ ] All `Superadmin/Apis` tests pass
- [ ] `composer test` green
- [ ] Picker switches tenant + persists across reload
- [ ] Seed creates 3 credentials in picked tenant's DB; audit row written
- [ ] Rotate via header `⟳` works
- [ ] Try-It hits the picked tenant's domain (verified in Equivalent cURL)
- [ ] Docs tab renders cards as designed

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

---

## Self-Review Notes

**Spec coverage:** Picker (Task 7), persistence (Task 1), resolver (Task 2), seed UI (Task 6), rotate UI from header (Task 7), per-tenant emails + audit row (Task 3), runner refactor (Task 4), TryIt re-route (Task 5), Docs tab Swagger rewrite (Task 8), thin scrollbar + wider list (Tasks 7+9). All spec requirements have at least one task.

**Type consistency:** `TargetTenantResolver::current()`, `currentDomain()`, `listAvailable()`, `setForActor()`, `primaryDomainFor()` are referenced consistently across Tasks 5–8. `TesterCredentialSeeder::seedFor(Tenant)` is called the same way everywhere. `ApiTestRunner::run(..., ?string $targetDomain = null)` matches the call site in Task 5.

**Placeholder scan:** No "TBD" or "implement later" markers. Each test step shows complete test code. Each implementation step shows complete code or exact edits. Each test command shows the expected outcome.

**Known soft spots:**
- Task 1's migration assumes `tenants.id` is a string. If the existing tenant migration uses a different type, adjust the FK column type in Step 3 to match. The plan says to verify this explicitly.
- Task 9's `@layer utilities` placement depends on whether the existing block is reused or a new one is added. The instructions handle both cases.
- Task 10 Step 5 (AGENTS.md update) is conditional on what AGENTS.md currently says — the executor should read it and decide.
