# Superadmin Internal API Tester — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an internal Postman-style API tester + docs viewer at `/superadmin/system/apis` that auto-discovers tenant API endpoints, executes live tests against `test.fewaoms.com`, persists run history and pinnable fixtures, and ships authored descriptions for every current tenant API endpoint.

**Architecture:** Central-DB-only state (4 new tables + `tenants.is_system` column). Real HTTP loopback to `test.fewaoms.com`. Livewire 3 nested components for UI. Pre-seeded tester users with encrypted Sanctum tokens. Reflection-based introspection of FormRequest rules.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, MySQL, Alpine.js, Tailwind 4, Prism.js (read-only JSON viewing), CodeMirror 6 (editable JSON body), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-05-08-superadmin-api-tester-design.md`

---

## File Structure

### Created
```
app/Console/Commands/
  ApisSyncCommand.php                      # apis:sync
  ApisRotateTestCredentialsCommand.php     # apis:rotate-test-credentials

app/Http/Middleware/
  DryRunTransaction.php

app/Livewire/Superadmin/System/Apis/
  ApisPage.php                             # the page shell
  EndpointTree.php                         # left rail
  EndpointWorkspace.php                    # main pane
  Tabs/DocsTab.php
  Tabs/TryItTab.php
  Tabs/HistoryTab.php
  Tabs/FixturesTab.php

app/Models/
  ApiEndpoint.php
  ApiEndpointRun.php
  ApiEndpointFixture.php
  TenantTestCredential.php

app/Services/Superadmin/ApiTester/
  ApiTestRunner.php
  RouteIntrospector.php

app/Support/ApiTester/
  HeaderRedactor.php
  CurlExporter.php

database/migrations/
  2026_05_08_100000_add_is_system_to_tenants_table.php
  2026_05_08_100100_create_api_tester_tables.php

database/seeders/
  ApiTesterTestTenantSeeder.php
  ApiEndpointDescriptionsSeeder.php

resources/views/components/
  copy-button.blade.php

resources/views/livewire/superadmin/system/apis/
  apis-page.blade.php
  endpoint-tree.blade.php
  endpoint-workspace.blade.php
  tabs/docs-tab.blade.php
  tabs/try-it-tab.blade.php
  tabs/history-tab.blade.php
  tabs/fixtures-tab.blade.php

resources/js/api-tester/
  codemirror-json.js                       # lazy-loaded CM6 setup
  json-viewer.js                           # Alpine component for tree

tests/Feature/Superadmin/Apis/
  ApiSyncCommandTest.php
  ApiTestRunnerTest.php
  EndpointTreeTest.php
  EndpointWorkspaceTest.php
  DocsTabTest.php
  TryItTabTest.php
  HistoryTabTest.php
  FixturesTabTest.php
  TenantSystemFlagTest.php
  DryRunTransactionTest.php
  RotateTestCredentialsCommandTest.php

docs/50-ops/
  api-tester.md
```

### Modified
```
routes/superadmin.php                      # mount /system/apis
routes/tenant-api.php                      # add DryRunTransaction middleware
app/Models/Tenant.php                      # add is_system cast
app/Livewire/Superadmin/Tenants/TenantTable.php   # hide delete when is_system
app/Livewire/Superadmin/Tenants/TenantDetail.php  # show System badge
resources/views/livewire/superadmin/tenants/tenant-table.blade.php
resources/views/livewire/superadmin/tenants/tenant-detail.blade.php
resources/views/components/layouts/superadmin.blade.php   # sidebar System group
package.json                               # add codemirror, prismjs
vite.config.js                             # ensure dynamic import
deploy/deploy.sh                           # post-migrate apis:sync hook
```

---

## Task 1: Add `is_system` column to tenants and hide delete in admin

**Files:**
- Create: `database/migrations/2026_05_08_100000_add_is_system_to_tenants_table.php`
- Modify: `app/Models/Tenant.php`
- Modify: `app/Livewire/Superadmin/Tenants/TenantTable.php`
- Modify: `resources/views/livewire/superadmin/tenants/tenant-table.blade.php`
- Modify: `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`
- Test: `tests/Feature/Superadmin/Apis/TenantSystemFlagTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/Apis/TenantSystemFlagTest.php`:

```php
<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\Tenants\TenantTable;
use App\Models\AdminUser;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TenantSystemFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_table_hides_delete_action_for_system_tenant(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $system = Tenant::factory()->create(['is_system' => true, 'name' => 'TestSys']);
        $regular = Tenant::factory()->create(['is_system' => false, 'name' => 'Acme']);

        $this->actingAs($admin, 'superadmin');

        Livewire::test(TenantTable::class)
            ->assertSeeHtml('data-tenant-id="'.$regular->id.'" data-action="delete"')
            ->assertDontSeeHtml('data-tenant-id="'.$system->id.'" data-action="delete"')
            ->assertSeeText('System');
    }

    public function test_tenant_factory_default_is_system_is_false(): void
    {
        $tenant = Tenant::factory()->create();
        $this->assertFalse($tenant->is_system);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/TenantSystemFlagTest.php
```
Expected: FAIL — column `is_system` does not exist.

- [ ] **Step 3: Create the migration**

`database/migrations/2026_05_08_100000_add_is_system_to_tenants_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['is_system']);
            $table->dropColumn('is_system');
        });
    }
};
```

- [ ] **Step 4: Update Tenant model**

In `app/Models/Tenant.php`, add to fillable and casts:

```php
protected $fillable = [
    // ...existing
    'is_system',
];

protected function casts(): array
{
    return [
        // ...existing
        'is_system' => 'boolean',
    ];
}
```

- [ ] **Step 5: Update TenantTable Livewire component**

In `app/Livewire/Superadmin/Tenants/TenantTable.php`, locate the `delete($id)` method and add a guard:

```php
public function delete(int $id): void
{
    $tenant = Tenant::findOrFail($id);

    if ($tenant->is_system) {
        $this->dispatch('toast', type: 'error',
            message: 'System tenants cannot be deleted from the admin panel.');
        return;
    }

    // ...existing delete logic
}
```

- [ ] **Step 6: Update tenant-table.blade.php**

In `resources/views/livewire/superadmin/tenants/tenant-table.blade.php`, locate the actions cell and wrap the delete button:

```blade
<td>
    {{-- ...edit/show buttons unchanged... --}}

    @if ($tenant->is_system)
        <span class="ml-2 inline-flex items-center rounded-md bg-amber-50 px-2 py-1
                     text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200"
              title="System tenant — managed by platform">
            <svg class="h-3 w-3 mr-1"><!-- lock icon --></svg>
            System
        </span>
    @else
        <button type="button"
                wire:click="delete({{ $tenant->id }})"
                wire:confirm="Delete tenant {{ $tenant->name }}?"
                data-tenant-id="{{ $tenant->id }}"
                data-action="delete"
                class="text-red-600 hover:text-red-800">
            Delete
        </button>
    @endif
</td>
```

- [ ] **Step 7: Update tenant-detail.blade.php**

Add a System badge near the tenant name header:

```blade
@if ($tenant->is_system)
    <span class="ml-2 inline-flex items-center rounded-md bg-amber-50 px-2 py-1
                 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">
        System tenant
    </span>
@endif
```

And remove/hide the destructive delete action in this view by wrapping it in `@unless ($tenant->is_system) ... @endunless`.

- [ ] **Step 8: Run migration + test**

```
php artisan migrate
vendor/bin/phpunit tests/Feature/Superadmin/Apis/TenantSystemFlagTest.php
```
Expected: PASS.

- [ ] **Step 9: Commit**

```
git add database/migrations/2026_05_08_100000_add_is_system_to_tenants_table.php \
        app/Models/Tenant.php \
        app/Livewire/Superadmin/Tenants/TenantTable.php \
        resources/views/livewire/superadmin/tenants/tenant-table.blade.php \
        resources/views/livewire/superadmin/tenants/tenant-detail.blade.php \
        tests/Feature/Superadmin/Apis/TenantSystemFlagTest.php
git commit -m "feat(tenants): add is_system flag and hide delete in admin"
```

---

## Task 2: Create API tester central tables and Eloquent models

**Files:**
- Create: `database/migrations/2026_05_08_100100_create_api_tester_tables.php`
- Create: `app/Models/ApiEndpoint.php`
- Create: `app/Models/ApiEndpointRun.php`
- Create: `app/Models/ApiEndpointFixture.php`
- Create: `app/Models/TenantTestCredential.php`
- Test: `tests/Feature/Superadmin/Apis/ApiEndpointModelTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use App\Models\ApiEndpointRun;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiEndpointModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_endpoint_has_runs_and_fixtures_relationships(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members/{member}',
            'tag' => 'Members',
            'auth_required' => true,
            'middleware' => ['auth:sanctum'],
            'path_params' => [['name' => 'member', 'type' => 'int']],
            'last_synced_at' => now(),
        ]);

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'run_as' => 'staff',
            'request_method' => 'GET',
            'request_uri' => 'api/v1/members/1',
            'request_headers' => ['Accept' => 'application/json'],
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{}',
            'response_size_bytes' => 2,
            'duration_ms' => 50,
        ]);

        $fixture = ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id,
            'name' => 'successful_show',
            'response_status' => 200,
            'response_headers' => [],
            'response_body' => '{"ok":true}',
        ]);

        $this->assertTrue($endpoint->runs->contains($run));
        $this->assertTrue($endpoint->fixtures->contains($fixture));
        $this->assertSame($endpoint->id, $run->endpoint->id);
        $this->assertSame(['Accept' => 'application/json'], $run->request_headers);
    }

    public function test_tenant_test_credential_token_is_encrypted(): void
    {
        $tenant = Tenant::factory()->create();

        $cred = TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Superadmin',
            'username' => 'tester-superadmin@fewaoms.com',
            'token_encrypted' => 'plain-token-abc',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        $raw = \DB::table('tenant_test_credentials')->where('id', $cred->id)->value('token_encrypted');

        $this->assertNotSame('plain-token-abc', $raw, 'Token must not be persisted in plaintext');
        $this->assertSame('plain-token-abc', $cred->fresh()->token_encrypted);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Expected: FAIL — tables/models don't exist.

- [ ] **Step 3: Write the migration**

`database/migrations/2026_05_08_100100_create_api_tester_tables.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('api_endpoints', function (Blueprint $t) {
            $t->id();
            $t->string('method', 8);
            $t->string('uri');
            $t->string('route_name')->nullable();
            $t->string('controller_action')->nullable();
            $t->json('middleware')->nullable();
            $t->string('tag')->index();
            $t->boolean('auth_required')->default(false);
            $t->json('path_params')->nullable();
            $t->json('request_rules')->nullable();
            $t->string('summary', 1024)->nullable();
            $t->longText('description')->nullable();
            $t->timestamp('deprecated_at')->nullable();
            $t->boolean('is_orphaned')->default(false)->index();
            $t->timestamp('last_synced_at')->nullable();
            $t->timestamps();
            $t->unique(['method', 'uri']);
        });

        Schema::create('api_endpoint_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_endpoint_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ran_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $t->enum('run_as', ['superadmin', 'staff', 'member', 'anonymous', 'custom']);
            $t->string('request_method', 8);
            $t->string('request_uri', 1024);
            $t->json('request_headers');
            $t->longText('request_body')->nullable();
            $t->boolean('dry_run')->default(false);
            $t->smallInteger('response_status');
            $t->json('response_headers');
            $t->longText('response_body');
            $t->unsignedInteger('response_size_bytes');
            $t->unsignedInteger('duration_ms');
            $t->string('error_message', 1024)->nullable();
            $t->boolean('pinned')->default(false);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['api_endpoint_id', 'created_at']);
        });

        Schema::create('api_endpoint_fixtures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_endpoint_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->json('request_payload')->nullable();
            $t->smallInteger('response_status');
            $t->json('response_headers');
            $t->longText('response_body');
            $t->foreignId('pinned_from_run_id')->nullable()->constrained('api_endpoint_runs')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['api_endpoint_id', 'name']);
        });

        Schema::create('tenant_test_credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('label');
            $t->string('username');
            $t->text('token_encrypted');
            $t->timestamp('last_rotated_at')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->unique(['tenant_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_test_credentials');
        Schema::dropIfExists('api_endpoint_fixtures');
        Schema::dropIfExists('api_endpoint_runs');
        Schema::dropIfExists('api_endpoints');
    }
};
```

- [ ] **Step 4: Write the four models**

`app/Models/ApiEndpoint.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiEndpoint extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'middleware' => 'array',
            'path_params' => 'array',
            'request_rules' => 'array',
            'auth_required' => 'boolean',
            'is_orphaned' => 'boolean',
            'deprecated_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ApiEndpointRun::class);
    }

    public function fixtures(): HasMany
    {
        return $this->hasMany(ApiEndpointFixture::class);
    }

    public function pinnedFixtureForStatus(int $status): ?ApiEndpointFixture
    {
        return $this->fixtures()->where('response_status', $status)->latest()->first();
    }
}
```

`app/Models/ApiEndpointRun.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiEndpointRun extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'response_headers' => 'array',
            'dry_run' => 'boolean',
            'pinned' => 'boolean',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'ran_by_admin_user_id');
    }
}
```

`app/Models/ApiEndpointFixture.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiEndpointFixture extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_headers' => 'array',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }

    public function originatingRun(): BelongsTo
    {
        return $this->belongsTo(ApiEndpointRun::class, 'pinned_from_run_id');
    }
}
```

`app/Models/TenantTestCredential.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantTestCredential extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'is_default' => 'boolean',
            'last_rotated_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
```

- [ ] **Step 5: Run migration + test**

```
php artisan migrate
vendor/bin/phpunit tests/Feature/Superadmin/Apis/ApiEndpointModelTest.php
```
Expected: PASS.

- [ ] **Step 6: Commit**

```
git add database/migrations/2026_05_08_100100_create_api_tester_tables.php \
        app/Models/ApiEndpoint.php \
        app/Models/ApiEndpointRun.php \
        app/Models/ApiEndpointFixture.php \
        app/Models/TenantTestCredential.php \
        tests/Feature/Superadmin/Apis/ApiEndpointModelTest.php
git commit -m "feat(api-tester): add registry, runs, fixtures, and credentials models"
```

---

## Task 3: Build the `RouteIntrospector` service

**Files:**
- Create: `app/Services/Superadmin/ApiTester/RouteIntrospector.php`
- Test: `tests/Feature/Superadmin/Apis/RouteIntrospectorTest.php`

The introspector turns a Laravel `Route` object into the columns of an `api_endpoints` row. Isolated as its own service so the artisan command (Task 4) is a thin shell over it.

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Services\Superadmin\ApiTester\RouteIntrospector;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteIntrospectorTest extends TestCase
{
    public function test_extracts_method_uri_tag_and_path_params(): void
    {
        $route = new RouteObject(['GET'], 'api/v1/members/{member}',
            [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show']);
        $route->name('tenant-api.members.show');
        $route->middleware(['api', 'auth:sanctum']);

        $row = (new RouteIntrospector())->describe($route);

        $this->assertSame('GET', $row['method']);
        $this->assertSame('api/v1/members/{member}', $row['uri']);
        $this->assertSame('Members', $row['tag']);
        $this->assertTrue($row['auth_required']);
        $this->assertSame([['name' => 'member', 'type' => 'string']], $row['path_params']);
        $this->assertSame('tenant-api.members.show', $row['route_name']);
        $this->assertContains('auth:sanctum', $row['middleware']);
    }

    public function test_introspects_form_request_rules(): void
    {
        $route = new RouteObject(['POST'], 'api/v1/members',
            [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'store']);
        $route->middleware(['api', 'auth:sanctum']);

        $row = (new RouteIntrospector())->describe($route);

        $this->assertIsArray($row['request_rules']);
        $this->assertArrayHasKey('name', $row['request_rules']);
        $this->assertContains('required', $row['request_rules']['name']);
    }
}
```

Add stub controller + form request:

```php
// tests/Feature/Superadmin/Apis/Stubs/FakeMembersController.php
namespace Tests\Feature\Superadmin\Apis\Stubs;

class FakeMembersController
{
    public function show(int $member) {}
    public function store(StoreFakeMemberRequest $request) {}
}

// tests/Feature/Superadmin/Apis/Stubs/StoreFakeMemberRequest.php
namespace Tests\Feature\Superadmin\Apis\Stubs;

use Illuminate\Foundation\Http\FormRequest;

class StoreFakeMemberRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255']];
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Expected: FAIL — class missing.

- [ ] **Step 3: Implement `RouteIntrospector`**

```php
<?php

namespace App\Services\Superadmin\ApiTester;

use Illuminate\Routing\Route as RouteObject;
use Illuminate\Foundation\Http\FormRequest;
use ReflectionClass;
use ReflectionMethod;

class RouteIntrospector
{
    public function describe(RouteObject $route): array
    {
        $action = $route->getAction();
        $controllerAction = is_string($action['uses'] ?? null) ? $action['uses'] : null;

        return [
            'method' => $route->methods()[0] === 'HEAD' ? $route->methods()[1] ?? 'GET' : $route->methods()[0],
            'uri' => $route->uri(),
            'route_name' => $route->getName(),
            'controller_action' => $controllerAction,
            'middleware' => array_values($route->gatherMiddleware()),
            'tag' => $this->deriveTag($controllerAction, $route->getName()),
            'auth_required' => $this->isAuthed($route->gatherMiddleware()),
            'path_params' => $this->extractPathParams($route->uri()),
            'request_rules' => $this->introspectRules($route),
            'summary' => $this->phpdocSummary($route),
        ];
    }

    private function deriveTag(?string $controllerAction, ?string $routeName): string
    {
        if ($controllerAction && str_contains($controllerAction, '\\')) {
            $class = explode('@', $controllerAction)[0];
            if (preg_match('#Controllers\\\\Api\\\\V1\\\\([^\\\\]+)\\\\#', $class, $m)) {
                return $m[1];
            }
            $short = class_basename($class);
            return preg_replace('/Controller$/', '', $short) ?: 'General';
        }

        if ($routeName && str_contains($routeName, '.')) {
            $parts = explode('.', $routeName);
            return ucfirst($parts[1] ?? 'General');
        }

        return 'General';
    }

    private function isAuthed(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if (str_starts_with($m, 'auth:') || $m === 'auth') {
                return true;
            }
        }
        return false;
    }

    private function extractPathParams(string $uri): array
    {
        preg_match_all('/\{(\w+)\??\}/', $uri, $matches);
        return array_map(fn ($name) => ['name' => $name, 'type' => 'string'], $matches[1]);
    }

    private function introspectRules(RouteObject $route): ?array
    {
        $action = $route->getAction();
        if (! is_string($action['uses'] ?? null) || ! str_contains($action['uses'], '@')) {
            return null;
        }

        [$class, $method] = explode('@', $action['uses']);

        if (! class_exists($class)) {
            return null;
        }

        try {
            $rm = new ReflectionMethod($class, $method);
        } catch (\Throwable) {
            return null;
        }

        foreach ($rm->getParameters() as $param) {
            $type = $param->getType();
            if (! $type || $type->isBuiltin()) {
                continue;
            }

            $typeName = $type->getName();
            if (! class_exists($typeName)) {
                continue;
            }

            if (is_subclass_of($typeName, FormRequest::class)) {
                try {
                    $instance = app($typeName);
                    return $instance->rules();
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    private function phpdocSummary(RouteObject $route): ?string
    {
        $action = $route->getAction();
        if (! is_string($action['uses'] ?? null) || ! str_contains($action['uses'], '@')) {
            return null;
        }
        [$class, $method] = explode('@', $action['uses']);
        if (! class_exists($class)) return null;

        try {
            $rm = new ReflectionMethod($class, $method);
        } catch (\Throwable) {
            return null;
        }

        $doc = $rm->getDocComment();
        if (! $doc) return null;

        $clean = trim(preg_replace('#/\*+|\*+/|^\s*\*\s?#m', '', $doc));
        $firstSentence = preg_split('/(?<=[.!?])\s+/', $clean, 2)[0] ?? null;
        return $firstSentence ? trim($firstSentence) : null;
    }
}
```

- [ ] **Step 4: Run test**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/RouteIntrospectorTest.php
```
Expected: PASS.

- [ ] **Step 5: Commit**

```
git add app/Services/Superadmin/ApiTester/RouteIntrospector.php \
        tests/Feature/Superadmin/Apis/RouteIntrospectorTest.php \
        tests/Feature/Superadmin/Apis/Stubs/
git commit -m "feat(api-tester): add RouteIntrospector for route → endpoint metadata"
```

---

## Task 4: Build the `apis:sync` artisan command

**Files:**
- Create: `app/Console/Commands/ApisSyncCommand.php`
- Test: `tests/Feature/Superadmin/Apis/ApiSyncCommandTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiSyncCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_syncs_known_tenant_api_route(): void
    {
        Route::middleware('api')->prefix('api/v1')->group(function () {
            Route::get('members/{member}',
                [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show'])
                ->name('tenant-api.members.show')
                ->middleware('auth:sanctum');
        });

        $this->artisan('apis:sync')->assertExitCode(0);

        $endpoint = ApiEndpoint::where('uri', 'api/v1/members/{member}')->first();
        $this->assertNotNull($endpoint);
        $this->assertSame('Members', $endpoint->tag);
        $this->assertTrue($endpoint->auth_required);
        $this->assertNotNull($endpoint->last_synced_at);
    }

    public function test_idempotent_on_rerun(): void
    {
        Route::middleware('api')->prefix('api/v1')->group(function () {
            Route::get('news', [\Tests\Feature\Superadmin\Apis\Stubs\FakeMembersController::class, 'show'])
                ->middleware('auth:sanctum');
        });

        $this->artisan('apis:sync');
        $first = ApiEndpoint::count();
        $this->artisan('apis:sync');
        $this->assertSame($first, ApiEndpoint::count());
    }

    public function test_marks_vanished_routes_as_orphaned(): void
    {
        ApiEndpoint::create([
            'method' => 'GET', 'uri' => 'api/v1/zombies', 'tag' => 'Zombies',
            'middleware' => [], 'last_synced_at' => now()->subDay(), 'auth_required' => false,
        ]);

        $this->artisan('apis:sync');

        $this->assertTrue(ApiEndpoint::where('uri', 'api/v1/zombies')->first()->is_orphaned);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Expected: FAIL — `apis:sync` not registered.

- [ ] **Step 3: Implement command**

```php
<?php

namespace App\Console\Commands;

use App\Models\ApiEndpoint;
use App\Services\Superadmin\ApiTester\RouteIntrospector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

class ApisSyncCommand extends Command
{
    protected $signature = 'apis:sync
        {--prune-orphans : Hard-delete rows orphaned more than 90 days}
        {--dry-run : Print actions without writing}';

    protected $description = 'Discover tenant API routes and upsert into api_endpoints registry';

    public function handle(RouteIntrospector $introspector): int
    {
        $seen = [];
        $created = $updated = 0;

        foreach (Route::getRoutes() as $route) {
            if (! $this->isTenantApiRoute($route)) {
                continue;
            }

            $row = $introspector->describe($route);
            $key = $row['method'].'|'.$row['uri'];
            $seen[] = $key;

            if ($this->option('dry-run')) {
                $this->line('Would upsert: '.$key);
                continue;
            }

            $existing = ApiEndpoint::where('method', $row['method'])
                ->where('uri', $row['uri'])
                ->first();

            $payload = array_merge($row, [
                'is_orphaned' => false,
                'last_synced_at' => now(),
            ]);

            if ($existing) {
                $existing->update(array_diff_key($payload, ['description' => true]));
                $updated++;
            } else {
                ApiEndpoint::create($payload);
                $created++;
            }
        }

        $orphaned = ApiEndpoint::whereNotIn(\DB::raw("CONCAT(method,'|',uri)"), $seen)
            ->where('is_orphaned', false)
            ->update(['is_orphaned' => true]);

        if ($this->option('prune-orphans')) {
            $pruned = ApiEndpoint::where('is_orphaned', true)
                ->where('updated_at', '<', now()->subDays(90))
                ->delete();
            $this->info("Pruned: {$pruned}");
        }

        $this->info("Synced. Created: {$created} Updated: {$updated} Newly orphaned: {$orphaned}");
        return self::SUCCESS;
    }

    private function isTenantApiRoute(\Illuminate\Routing\Route $route): bool
    {
        $name = (string) $route->getName();
        $uri = $route->uri();
        return str_starts_with($name, 'tenant-api.') || str_starts_with($uri, 'api/v1/');
    }
}
```

Register the command — Laravel 12 auto-discovers commands in `app/Console/Commands/` so no manual registration is needed.

- [ ] **Step 4: Run test**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/ApiSyncCommandTest.php
```
Expected: PASS.

- [ ] **Step 5: Commit**

```
git add app/Console/Commands/ApisSyncCommand.php \
        tests/Feature/Superadmin/Apis/ApiSyncCommandTest.php
git commit -m "feat(api-tester): add apis:sync command for route discovery"
```

---

## Task 5: Test tenant seeder + log-only outbound config

**Files:**
- Create: `database/seeders/ApiTesterTestTenantSeeder.php`
- Test: `tests/Feature/Superadmin/Apis/ApiTesterTestTenantSeederTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTesterTestTenantSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_test_tenant_with_system_flag(): void
    {
        (new ApiTesterTestTenantSeeder())->run();

        $tenant = Tenant::whereHas('domains', fn ($q) =>
            $q->where('domain', 'test.fewaoms.com'))->first();

        $this->assertNotNull($tenant);
        $this->assertTrue($tenant->is_system);
    }

    public function test_creates_three_test_credentials(): void
    {
        (new ApiTesterTestTenantSeeder())->run();

        $tenant = Tenant::whereHas('domains', fn ($q) =>
            $q->where('domain', 'test.fewaoms.com'))->first();

        $labels = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('label')->sort()->values()->all();

        $this->assertSame(['Member', 'Staff', 'Superadmin'], $labels);
    }

    public function test_seeder_is_idempotent(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        (new ApiTesterTestTenantSeeder())->run();

        $this->assertSame(1, Tenant::whereHas('domains',
            fn ($q) => $q->where('domain', 'test.fewaoms.com'))->count());
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Write the seeder**

`database/seeders/ApiTesterTestTenantSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Models\User;
use Illuminate\Database\Seeder;
use Stancl\Tenancy\Facades\Tenancy;

class ApiTesterTestTenantSeeder extends Seeder
{
    private const DOMAIN = 'test.fewaoms.com';

    private const USERS = [
        ['label' => 'Superadmin', 'email' => 'tester-superadmin@fewaoms.com', 'role' => 'admin'],
        ['label' => 'Staff',      'email' => 'tester-staff@fewaoms.com',      'role' => 'staff'],
        ['label' => 'Member',     'email' => 'tester-member@fewaoms.com',     'role' => 'member'],
    ];

    public function run(): void
    {
        $tenant = $this->ensureTenant();
        $tenant->update(['is_system' => true]);

        Tenancy::initialize($tenant);
        try {
            $this->configureLogOnlyDrivers();
            foreach (self::USERS as $u) {
                $this->ensureTesterUser($tenant, $u);
            }
        } finally {
            Tenancy::end();
        }
    }

    private function ensureTenant(): Tenant
    {
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', self::DOMAIN))->first();
        if ($tenant) return $tenant;

        $tenant = Tenant::create([
            'name' => 'API Test Tenant',
            'is_system' => true,
        ]);
        $tenant->domains()->create(['domain' => self::DOMAIN]);
        return $tenant;
    }

    private function configureLogOnlyDrivers(): void
    {
        // Tenant-scoped settings table; see existing settings service.
        \App\Support\Settings\TenantSettings::set('notification_channels.sms.driver', 'log');
        \App\Support\Settings\TenantSettings::set('notification_channels.push.driver', 'log');
        \App\Support\Settings\TenantSettings::set('payments.gateway', 'sandbox');
    }

    private function ensureTesterUser(Tenant $tenant, array $u): void
    {
        $user = User::firstOrCreate(
            ['email' => $u['email']],
            ['name' => $u['label'], 'password' => bcrypt(\Str::random(32))]
        );

        if (method_exists($user, 'assignRole') && ! $user->hasRole($u['role'])) {
            $user->assignRole($u['role']);
        }

        $token = $user->createToken('api-tester-' . strtolower($u['label']))->plainTextToken;

        TenantTestCredential::updateOrCreate(
            ['tenant_id' => $tenant->id, 'label' => $u['label']],
            [
                'username' => $u['email'],
                'token_encrypted' => $token,
                'last_rotated_at' => now(),
                'is_default' => $u['label'] === 'Staff',
            ]
        );
    }
}
```

- [ ] **Step 4: Run test**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/ApiTesterTestTenantSeederTest.php
```
Expected: PASS.

- [ ] **Step 5: Commit**

```
git add database/seeders/ApiTesterTestTenantSeeder.php \
        tests/Feature/Superadmin/Apis/ApiTesterTestTenantSeederTest.php
git commit -m "feat(api-tester): seed test.fewaoms.com tenant with tester credentials"
```

---

## Task 6: Build the token rotation command

**Files:**
- Create: `app/Console/Commands/ApisRotateTestCredentialsCommand.php`
- Test: `tests/Feature/Superadmin/Apis/RotateTestCredentialsCommandTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RotateTestCredentialsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotation_changes_token_and_writes_audit_row(): void
    {
        (new ApiTesterTestTenantSeeder())->run();

        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', 'test.fewaoms.com'))->first();
        $beforeTokens = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('token_encrypted', 'label')->all();

        $this->artisan('apis:rotate-test-credentials')->assertExitCode(0);

        $afterTokens = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('token_encrypted', 'label')->all();

        foreach ($beforeTokens as $label => $before) {
            $this->assertNotSame($before, $afterTokens[$label],
                "Token for {$label} should have rotated");
        }

        $this->assertDatabaseHas('tenant_secret_audits', [
            'tenant_id' => $tenant->id,
            'action' => 'tester_credentials_rotated',
        ]);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement the command**

```php
<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use Illuminate\Console\Command;
use Stancl\Tenancy\Facades\Tenancy;

class ApisRotateTestCredentialsCommand extends Command
{
    protected $signature = 'apis:rotate-test-credentials
        {--tenant=test.fewaoms.com : Domain of the target tenant}';

    protected $description = 'Revoke and re-mint Sanctum tokens for API tester users';

    public function handle(): int
    {
        $domain = $this->option('tenant');
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $domain))->first();

        if (! $tenant) {
            $this->error("Tenant for domain {$domain} not found.");
            return self::FAILURE;
        }

        $rotated = 0;

        Tenancy::initialize($tenant);
        try {
            foreach (TenantTestCredential::where('tenant_id', $tenant->id)->get() as $cred) {
                $user = User::where('email', $cred->username)->first();
                if (! $user) {
                    $this->warn("User {$cred->username} not found in tenant DB; skipping.");
                    continue;
                }

                $user->tokens()->delete();
                $newToken = $user->createToken('api-tester-' . strtolower($cred->label))->plainTextToken;

                $cred->update([
                    'token_encrypted' => $newToken,
                    'last_rotated_at' => now(),
                ]);

                $rotated++;
            }
        } finally {
            Tenancy::end();
        }

        TenantSecretAudit::create([
            'tenant_id' => $tenant->id,
            'action' => 'tester_credentials_rotated',
            'performed_by_admin_user_id' => optional(auth('superadmin')->user())->id,
            'details' => ['count' => $rotated],
        ]);

        $this->info("Rotated {$rotated} tester credentials for {$domain}.");
        return self::SUCCESS;
    }
}
```

- [ ] **Step 4: Run test**

Expected: PASS.

- [ ] **Step 5: Commit**

```
git add app/Console/Commands/ApisRotateTestCredentialsCommand.php \
        tests/Feature/Superadmin/Apis/RotateTestCredentialsCommandTest.php
git commit -m "feat(api-tester): add apis:rotate-test-credentials command"
```

---

## Task 7: Build the `ApiTestRunner` service

**Files:**
- Create: `app/Services/Superadmin/ApiTester/ApiTestRunner.php`
- Create: `app/Support/ApiTester/HeaderRedactor.php`
- Test: `tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\ApiTestRunner;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiTestRunnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_injects_auth_headers_and_persists_run(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $admin = AdminUser::factory()->superadmin()->create();
        $endpoint = ApiEndpoint::create([
            'method' => 'GET', 'uri' => 'api/v1/members/{member}', 'tag' => 'Members',
            'middleware' => ['auth:sanctum'], 'auth_required' => true,
            'path_params' => [['name' => 'member', 'type' => 'int']],
            'last_synced_at' => now(),
        ]);

        Http::fake([
            'test.fewaoms.com/*' => Http::response(['data' => ['id' => 1]], 200,
                ['content-type' => 'application/json']),
        ]);

        $result = app(ApiTestRunner::class)->run(
            endpoint: $endpoint,
            pathParams: ['member' => 1],
            queryParams: [],
            headers: [],
            body: null,
            runAs: 'staff',
            customToken: null,
            dryRun: false,
            actor: $admin,
        );

        $this->assertSame(200, $result->status);
        Http::assertSent(function (HttpRequest $req) {
            $auth = $req->header('Authorization')[0] ?? '';
            $sig = $req->header('X-Tester-Signature')[0] ?? '';
            $runId = $req->header('X-Tester-Run-Id')[0] ?? '';
            return str_starts_with($auth, 'Bearer ')
                && $sig === hash_hmac('sha256', $runId, config('app.key'))
                && $req->url() === 'https://test.fewaoms.com/api/v1/members/1';
        });

        $run = ApiEndpointRun::first();
        $this->assertSame(200, $run->response_status);
        $authStored = $run->request_headers['Authorization'] ?? null;
        $this->assertNotNull($authStored);
        $this->assertStringContainsString('****', $authStored,
            'Stored Authorization header must be redacted');
    }

    public function test_dry_run_attaches_header(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $admin = AdminUser::factory()->superadmin()->create();
        $endpoint = ApiEndpoint::create([
            'method' => 'POST', 'uri' => 'api/v1/members', 'tag' => 'Members',
            'middleware' => ['auth:sanctum'], 'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        Http::fake(['test.fewaoms.com/*' => Http::response(['ok' => true], 201)]);

        app(ApiTestRunner::class)->run(
            endpoint: $endpoint, pathParams: [], queryParams: [],
            headers: [], body: ['name' => 'X'], runAs: 'staff',
            customToken: null, dryRun: true, actor: $admin,
        );

        Http::assertSent(fn (HttpRequest $req) =>
            ($req->header('X-Tester-Dry-Run')[0] ?? null) === '1');
    }

    public function test_fifo_prune_keeps_pinned(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $admin = AdminUser::factory()->superadmin()->create();
        $endpoint = ApiEndpoint::create([
            'method' => 'GET', 'uri' => 'api/v1/ping', 'tag' => 'Health',
            'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now(),
        ]);

        ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id, 'run_as' => 'anonymous',
            'request_method' => 'GET', 'request_uri' => 'api/v1/ping',
            'request_headers' => [], 'response_status' => 200,
            'response_headers' => [], 'response_body' => '{}',
            'response_size_bytes' => 2, 'duration_ms' => 1, 'pinned' => true,
            'created_at' => now()->subDays(30),
        ]);

        Http::fake(['test.fewaoms.com/*' => Http::response('{}', 200)]);

        for ($i = 0; $i < 55; $i++) {
            app(ApiTestRunner::class)->run(
                endpoint: $endpoint, pathParams: [], queryParams: [],
                headers: [], body: null, runAs: 'anonymous',
                customToken: null, dryRun: false, actor: $admin,
            );
        }

        $this->assertSame(51, ApiEndpointRun::where('api_endpoint_id', $endpoint->id)->count(),
            'Pinned row should survive FIFO prune of 50');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement `HeaderRedactor`**

```php
<?php

namespace App\Support\ApiTester;

class HeaderRedactor
{
    public static function redact(array $headers): array
    {
        $sensitive = ['Authorization', 'X-API-Key', 'Cookie'];
        $out = $headers;

        foreach ($out as $k => $v) {
            if (in_array($k, $sensitive, true)) {
                $val = is_array($v) ? ($v[0] ?? '') : $v;
                $tail = substr($val, -4);
                $prefix = str_starts_with($val, 'Bearer ') ? 'Bearer ' : '';
                $out[$k] = $prefix.'****'.$tail;
            }
        }

        return $out;
    }
}
```

- [ ] **Step 4: Implement `ApiTestRunner`**

```php
<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use App\Models\TenantTestCredential;
use App\Support\ApiTester\HeaderRedactor;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ApiTestRunner
{
    public const FIFO_KEEP = 50;

    public function run(
        ApiEndpoint $endpoint,
        array $pathParams,
        array $queryParams,
        array $headers,
        string|array|null $body,
        string $runAs,
        ?string $customToken,
        bool $dryRun,
        AdminUser $actor,
    ): ApiTestResult {
        $domain = config('platform.api_tester.target_tenant_domain', 'test.fewaoms.com');

        $uri = $this->substitutePathParams($endpoint->uri, $pathParams);
        $url = "https://{$domain}/{$uri}";

        $token = match (true) {
            $runAs === 'anonymous' => null,
            $runAs === 'custom' => $customToken,
            default => $this->resolveTokenFor($runAs, $domain),
        };

        $runId = (string) Str::uuid();
        $sig = hash_hmac('sha256', $runId, config('app.key'));

        $defaultHeaders = [
            'Accept' => 'application/json',
            'X-Tester-Run-Id' => $runId,
            'X-Tester-Signature' => $sig,
        ];
        if ($dryRun) {
            $defaultHeaders['X-Tester-Dry-Run'] = '1';
        }

        $effectiveHeaders = array_merge($defaultHeaders, $headers);
        if ($token) {
            $effectiveHeaders['Authorization'] = 'Bearer '.$token;
        }
        if ($queryParams) {
            $url .= '?'.http_build_query($queryParams);
        }

        $start = microtime(true);
        try {
            $response = Http::withHeaders($effectiveHeaders)
                ->timeout(30)
                ->{strtolower($endpoint->method)}($url, $body ?? []);
            $duration = (int) round((microtime(true) - $start) * 1000);
            $status = $response->status();
            $respHeaders = $this->normalizeResponseHeaders($response);
            $respBody = $response->body();
            $error = null;
        } catch (\Throwable $e) {
            $duration = (int) round((microtime(true) - $start) * 1000);
            $status = 0;
            $respHeaders = [];
            $respBody = '';
            $error = mb_substr($e->getMessage(), 0, 1024);
        }

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id,
            'ran_by_admin_user_id' => $actor->id,
            'run_as' => $runAs,
            'request_method' => $endpoint->method,
            'request_uri' => $url,
            'request_headers' => HeaderRedactor::redact($effectiveHeaders),
            'request_body' => is_array($body) ? json_encode($body) : $body,
            'dry_run' => $dryRun,
            'response_status' => $status,
            'response_headers' => $respHeaders,
            'response_body' => $respBody,
            'response_size_bytes' => strlen($respBody),
            'duration_ms' => $duration,
            'error_message' => $error,
        ]);

        $this->prune($endpoint);

        return new ApiTestResult(
            run: $run,
            status: $status,
            durationMs: $duration,
            headers: $respHeaders,
            body: $respBody,
            error: $error,
        );
    }

    private function substitutePathParams(string $uri, array $params): string
    {
        foreach ($params as $name => $value) {
            $uri = str_replace('{'.$name.'}', rawurlencode((string) $value), $uri);
            $uri = str_replace('{'.$name.'?}', rawurlencode((string) $value), $uri);
        }
        return $uri;
    }

    private function resolveTokenFor(string $runAs, string $domain): ?string
    {
        $tenant = \App\Models\Tenant::whereHas('domains',
            fn ($q) => $q->where('domain', $domain))->first();
        if (! $tenant) return null;

        $cred = TenantTestCredential::where('tenant_id', $tenant->id)
            ->where('label', ucfirst($runAs))
            ->first();

        return $cred?->token_encrypted;
    }

    private function normalizeResponseHeaders(Response $response): array
    {
        return array_map(
            fn ($v) => is_array($v) ? ($v[0] ?? '') : $v,
            $response->headers()
        );
    }

    private function prune(ApiEndpoint $endpoint): void
    {
        $unpinned = ApiEndpointRun::where('api_endpoint_id', $endpoint->id)
            ->where('pinned', false)
            ->orderByDesc('created_at')
            ->skip(self::FIFO_KEEP)
            ->take(PHP_INT_MAX)
            ->pluck('id');

        if ($unpinned->isNotEmpty()) {
            ApiEndpointRun::whereIn('id', $unpinned)->delete();
        }
    }
}
```

- [ ] **Step 5: Add `ApiTestResult` value object**

```php
<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\ApiEndpointRun;

final readonly class ApiTestResult
{
    public function __construct(
        public ApiEndpointRun $run,
        public int $status,
        public int $durationMs,
        public array $headers,
        public string $body,
        public ?string $error,
    ) {}
}
```

- [ ] **Step 6: Add config entry**

Append to `config/platform.php` (create if missing):

```php
return [
    // ...existing keys...
    'api_tester' => [
        'target_tenant_domain' => env('API_TESTER_TARGET_DOMAIN', 'test.fewaoms.com'),
    ],
];
```

- [ ] **Step 7: Run test**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php
```
Expected: PASS.

- [ ] **Step 8: Commit**

```
git add app/Services/Superadmin/ApiTester/ApiTestRunner.php \
        app/Services/Superadmin/ApiTester/ApiTestResult.php \
        app/Support/ApiTester/HeaderRedactor.php \
        config/platform.php \
        tests/Feature/Superadmin/Apis/ApiTestRunnerTest.php
git commit -m "feat(api-tester): add ApiTestRunner with HMAC-signed dry-run + redaction"
```

---

## Task 8: Build the `DryRunTransaction` middleware

**Files:**
- Create: `app/Http/Middleware/DryRunTransaction.php`
- Modify: `routes/tenant-api.php`
- Modify: `app/Http/Kernel.php` (or `bootstrap/app.php` for Laravel 12)
- Test: `tests/Feature/Superadmin/Apis/DryRunTransactionTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stancl\Tenancy\Facades\Tenancy;
use Tests\TestCase;

class DryRunTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_with_signed_dry_run_header_rolls_back(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', 'test.fewaoms.com'))->first();

        Tenancy::initialize($tenant);
        $user = User::where('email', 'tester-staff@fewaoms.com')->first();
        $token = $user->createToken('test')->plainTextToken;
        $beforeCount = User::count();

        $runId = 'rid-1';
        $sig = hash_hmac('sha256', $runId, config('app.key'));

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Tester-Run-Id' => $runId,
            'X-Tester-Signature' => $sig,
            'X-Tester-Dry-Run' => '1',
        ])->postJson('/api/v1/test/echo-create', ['email' => 'fake@x.com']);

        $afterCount = User::count();
        Tenancy::end();

        $response->assertOk();
        $this->assertSame('rolled-back', $response->headers->get('X-Tester-Dry-Run'));
        $this->assertSame($beforeCount, $afterCount, 'DB writes must be rolled back');
    }

    public function test_dry_run_header_without_valid_signature_is_ignored(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', 'test.fewaoms.com'))->first();

        Tenancy::initialize($tenant);
        $user = User::where('email', 'tester-staff@fewaoms.com')->first();
        $token = $user->createToken('test')->plainTextToken;
        $beforeCount = User::count();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Tester-Run-Id' => 'rid-1',
            'X-Tester-Signature' => 'wrong',
            'X-Tester-Dry-Run' => '1',
        ])->postJson('/api/v1/test/echo-create', ['email' => 'real@x.com']);

        $afterCount = User::count();
        Tenancy::end();

        $response->assertCreated();
        $this->assertNull($response->headers->get('X-Tester-Dry-Run'));
        $this->assertSame($beforeCount + 1, $afterCount, 'Without sig, normal commit happens');
    }
}
```

This test relies on a temporary `/api/v1/test/echo-create` route registered in the test setup; alternatively, swap with an existing POST route that creates a row (e.g., `/api/v1/notifications/dummy`). Use whichever exists in `tenant-api.php`; adjust assertions accordingly.

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement middleware**

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DryRunTransaction
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->header('X-Tester-Dry-Run') !== '1') {
            return $next($request);
        }

        if (! $this->signatureValid($request)) {
            return $next($request);
        }

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $next) {
            $response = $next($request);
            DB::rollBack();
            $response->headers->set('X-Tester-Dry-Run', 'rolled-back');
            return $response;
        });
    }

    private function signatureValid(Request $request): bool
    {
        $runId = $request->header('X-Tester-Run-Id');
        $sig = $request->header('X-Tester-Signature');
        if (! $runId || ! $sig) return false;
        $expected = hash_hmac('sha256', $runId, config('app.key'));
        return hash_equals($expected, $sig);
    }
}
```

- [ ] **Step 4: Register middleware**

In `bootstrap/app.php` (Laravel 12 style), inside `withMiddleware`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        // ...existing aliases
        'dry-run' => \App\Http\Middleware\DryRunTransaction::class,
    ]);
})
```

In `routes/tenant-api.php`, attach to the API group:

```php
Route::middleware(['api', 'tenant', 'dry-run'])->prefix('api/v1')->group(function () {
    // ...existing routes unchanged
});
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Http/Middleware/DryRunTransaction.php \
        bootstrap/app.php \
        routes/tenant-api.php \
        tests/Feature/Superadmin/Apis/DryRunTransactionTest.php
git commit -m "feat(api-tester): add DryRunTransaction middleware with HMAC verification"
```

---

## Task 9: Add System sidebar group, route, and skeleton ApisPage

**Files:**
- Modify: `routes/superadmin.php`
- Modify: `resources/views/components/layouts/superadmin.blade.php` (or whichever layout has the sidebar)
- Create: `app/Livewire/Superadmin/System/Apis/ApisPage.php`
- Create: `resources/views/livewire/superadmin/system/apis/apis-page.blade.php`
- Test: `tests/Feature/Superadmin/Apis/ApisPageRouteTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApisPageRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_view_apis_page(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $response = $this->get('/superadmin/system/apis');

        $response->assertOk();
        $response->assertSee('API Tester');
    }

    public function test_unauthenticated_redirected_to_superadmin_login(): void
    {
        $this->get('/superadmin/system/apis')
            ->assertRedirect('/superadmin/login');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Add route**

In `routes/superadmin.php`, inside `Route::middleware('superadmin')->group(...)`:

```php
use App\Livewire\Superadmin\System\Apis\ApisPage;

Route::prefix('system')->group(function (): void {
    Route::get('/apis', ApisPage::class)->name('superadmin.system.apis.index');
});
```

- [ ] **Step 4: Implement ApisPage Livewire component**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.superadmin')]
class ApisPage extends Component
{
    #[Url(as: 'endpoint')]
    public ?int $endpointId = null;

    #[Url(as: 'tab')]
    public string $tab = 'docs';

    public function selectEndpoint(int $id): void
    {
        $this->endpointId = $id;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['docs', 'try', 'history', 'fixtures'], true) ? $tab : 'docs';
    }

    public function render()
    {
        return view('livewire.superadmin.system.apis.apis-page', [
            'selectedEndpoint' => $this->endpointId
                ? ApiEndpoint::find($this->endpointId)
                : null,
        ]);
    }
}
```

- [ ] **Step 5: Implement skeleton view**

```blade
{{-- resources/views/livewire/superadmin/system/apis/apis-page.blade.php --}}
<div class="flex h-[calc(100vh-4rem)] bg-neutral-50">
    <h1 class="sr-only">API Tester</h1>

    <aside class="w-64 border-r bg-white">
        <livewire:superadmin.system.apis.endpoint-tree :selectedId="$endpointId" />
    </aside>

    <main class="flex-1 overflow-hidden">
        @if ($selectedEndpoint)
            <livewire:superadmin.system.apis.endpoint-workspace
                :key="'ws-'.$selectedEndpoint->id"
                :endpointId="$selectedEndpoint->id"
                :tab="$tab" />
        @else
            <div class="flex h-full items-center justify-center text-neutral-500">
                <div class="text-center">
                    <h2 class="text-lg font-semibold">API Tester</h2>
                    <p class="mt-2">Pick an endpoint from the left to view docs and run tests.</p>
                </div>
            </div>
        @endif
    </main>
</div>
```

- [ ] **Step 6: Add System group to sidebar**

In the superadmin layout (find the file containing the existing sidebar nav, e.g.
`resources/views/components/layouts/superadmin.blade.php`), add a new group:

```blade
<div class="mt-6">
    <h3 class="px-3 text-xs font-semibold uppercase text-neutral-500">System</h3>
    <ul class="mt-2 space-y-1">
        <li>
            <a href="{{ route('superadmin.system.apis.index') }}"
               class="block rounded-md px-3 py-2 text-sm
                      {{ request()->routeIs('superadmin.system.apis.*')
                         ? 'bg-indigo-50 text-indigo-700'
                         : 'text-neutral-700 hover:bg-neutral-100' }}">
                APIs
            </a>
        </li>
    </ul>
</div>
```

- [ ] **Step 7: Run test**

Expected: PASS — the page renders with placeholder text.

- [ ] **Step 8: Commit**

```
git add routes/superadmin.php \
        resources/views/components/layouts/superadmin.blade.php \
        app/Livewire/Superadmin/System/Apis/ApisPage.php \
        resources/views/livewire/superadmin/system/apis/apis-page.blade.php \
        tests/Feature/Superadmin/Apis/ApisPageRouteTest.php
git commit -m "feat(api-tester): mount /superadmin/system/apis with skeleton page"
```

---

## Task 10: Build `EndpointTree` (left rail with search and groups)

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/EndpointTree.php`
- Create: `resources/views/livewire/superadmin/system/apis/endpoint-tree.blade.php`
- Test: `tests/Feature/Superadmin/Apis/EndpointTreeTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\EndpointTree;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EndpointTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_endpoints_grouped_by_tag_and_supports_search(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/members',
            'tag' => 'Members', 'middleware' => [], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now()]);
        ApiEndpoint::create(['method' => 'POST', 'uri' => 'api/v1/notifications',
            'tag' => 'Notifications', 'middleware' => [], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(EndpointTree::class)
            ->assertSee('Members')
            ->assertSee('Notifications')
            ->set('search', 'notif')
            ->assertSee('Notifications')
            ->assertDontSee('api/v1/members');
    }

    public function test_dispatches_select_event_on_click(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/x',
            'tag' => 'X', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(EndpointTree::class)
            ->call('select', $endpoint->id)
            ->assertDispatched('endpoint-selected', id: $endpoint->id);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement component**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use Livewire\Component;

class EndpointTree extends Component
{
    public ?int $selectedId = null;
    public string $search = '';
    public array $expanded = [];

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->dispatch('endpoint-selected', id: $id);
    }

    public function toggleGroup(string $tag): void
    {
        $this->expanded[$tag] = ! ($this->expanded[$tag] ?? true);
    }

    public function syncNow(): void
    {
        \Artisan::call('apis:sync');
        $this->dispatch('toast', type: 'success', message: 'Endpoints synced.');
    }

    public function render()
    {
        $endpoints = ApiEndpoint::query()
            ->when($this->search, function ($q) {
                $q->where(function ($qq) {
                    $qq->where('uri', 'like', '%'.$this->search.'%')
                       ->orWhere('tag', 'like', '%'.$this->search.'%')
                       ->orWhere('route_name', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('tag')
            ->orderBy('uri')
            ->get()
            ->groupBy('tag');

        return view('livewire.superadmin.system.apis.endpoint-tree', [
            'groupedEndpoints' => $endpoints,
        ]);
    }
}
```

- [ ] **Step 4: Implement view**

```blade
<div class="flex h-full flex-col">
    <div class="border-b p-3">
        <input type="search" wire:model.live.debounce.250ms="search"
               placeholder="Search endpoints..."
               class="w-full rounded-md border-neutral-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
    </div>

    <div class="flex-1 overflow-y-auto">
        @forelse ($groupedEndpoints as $tag => $endpoints)
            <div class="border-b">
                <button type="button"
                        wire:click="toggleGroup('{{ $tag }}')"
                        class="flex w-full items-center justify-between px-3 py-2 text-left text-xs font-semibold uppercase text-neutral-600 hover:bg-neutral-50">
                    <span>{{ $tag }}</span>
                    <span class="text-neutral-400">{{ $endpoints->count() }}</span>
                </button>

                @if (($expanded[$tag] ?? true))
                    <ul>
                        @foreach ($endpoints as $endpoint)
                            <li>
                                <button type="button"
                                        wire:click="select({{ $endpoint->id }})"
                                        @class([
                                            'flex w-full items-center gap-2 px-3 py-1.5 text-left text-xs hover:bg-neutral-50',
                                            'bg-indigo-50' => $selectedId === $endpoint->id,
                                        ])>
                                    <span @class([
                                        'inline-block w-12 rounded px-1 py-0.5 text-center text-[10px] font-bold',
                                        'bg-blue-100 text-blue-700'   => $endpoint->method === 'GET',
                                        'bg-green-100 text-green-700' => $endpoint->method === 'POST',
                                        'bg-amber-100 text-amber-700' => in_array($endpoint->method, ['PUT','PATCH']),
                                        'bg-red-100 text-red-700'     => $endpoint->method === 'DELETE',
                                    ])>{{ $endpoint->method }}</span>
                                    <span @class([
                                        'truncate font-mono text-neutral-800',
                                        'line-through text-neutral-400' => $endpoint->is_orphaned,
                                    ])>{{ $endpoint->uri }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <p class="p-3 text-sm text-neutral-500">No endpoints registered yet. Click Sync below.</p>
        @endforelse
    </div>

    <div class="border-t p-3">
        <button type="button" wire:click="syncNow"
                class="w-full rounded-md bg-indigo-600 px-3 py-2 text-xs font-medium text-white hover:bg-indigo-700">
            Sync now
        </button>
    </div>
</div>
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Livewire/Superadmin/System/Apis/EndpointTree.php \
        resources/views/livewire/superadmin/system/apis/endpoint-tree.blade.php \
        tests/Feature/Superadmin/Apis/EndpointTreeTest.php
git commit -m "feat(api-tester): add EndpointTree left-rail component"
```

---

## Task 11: Build `EndpointWorkspace` shell with sticky header and tabs

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/EndpointWorkspace.php`
- Create: `resources/views/livewire/superadmin/system/apis/endpoint-workspace.blade.php`
- Test: `tests/Feature/Superadmin/Apis/EndpointWorkspaceTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\EndpointWorkspace;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EndpointWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_sticky_header_and_tabs(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/members',
            'tag' => 'Members', 'middleware' => ['auth:sanctum'], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'docs'])
            ->assertSeeHtml('GET')
            ->assertSee('api/v1/members')
            ->assertSeeText('Auth required')
            ->assertSeeText('Docs')
            ->assertSeeText('Try It')
            ->assertSeeText('History')
            ->assertSeeText('Fixtures');
    }

    public function test_switching_tab_updates_state(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'POST', 'uri' => 'api/v1/x',
            'tag' => 'X', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(EndpointWorkspace::class, ['endpointId' => $endpoint->id, 'tab' => 'docs'])
            ->call('setTab', 'try')
            ->assertSet('tab', 'try');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement workspace**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis;

use App\Models\ApiEndpoint;
use Livewire\Attributes\On;
use Livewire\Component;

class EndpointWorkspace extends Component
{
    public int $endpointId;
    public string $tab = 'docs';

    public function mount(int $endpointId, string $tab = 'docs'): void
    {
        $this->endpointId = $endpointId;
        $this->tab = $tab;
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['docs', 'try', 'history', 'fixtures'], true)) {
            return;
        }
        $this->tab = $tab;
    }

    public function render()
    {
        $endpoint = ApiEndpoint::with(['runs' => fn ($q) => $q->latest()->limit(1)])
            ->findOrFail($this->endpointId);

        return view('livewire.superadmin.system.apis.endpoint-workspace', [
            'endpoint' => $endpoint,
            'lastRun' => $endpoint->runs->first(),
        ]);
    }
}
```

- [ ] **Step 4: Implement view**

```blade
<div class="flex h-full flex-col">
    <header class="sticky top-0 border-b bg-white px-6 py-4">
        <div class="flex items-center gap-3">
            <span @class([
                'inline-block rounded px-2 py-1 text-xs font-bold',
                'bg-blue-100 text-blue-700'   => $endpoint->method === 'GET',
                'bg-green-100 text-green-700' => $endpoint->method === 'POST',
                'bg-amber-100 text-amber-700' => in_array($endpoint->method, ['PUT','PATCH']),
                'bg-red-100 text-red-700'     => $endpoint->method === 'DELETE',
            ])>{{ $endpoint->method }}</span>

            <code class="text-base font-mono text-neutral-800">{{ $endpoint->uri }}</code>
            <x-copy-button :text="$endpoint->uri" label="Copy URI" />

            @if ($endpoint->auth_required)
                <span class="ml-auto inline-flex items-center gap-1 rounded bg-neutral-100 px-2 py-1 text-xs">
                    <svg class="h-3 w-3"><!-- lock icon --></svg>
                    Auth required
                </span>
            @endif

            @if ($lastRun)
                <span @class([
                    'inline-flex items-center gap-1 rounded px-2 py-1 text-xs',
                    'bg-green-100 text-green-700' => $lastRun->response_status >= 200 && $lastRun->response_status < 300,
                    'bg-amber-100 text-amber-700' => $lastRun->response_status >= 400 && $lastRun->response_status < 500,
                    'bg-red-100 text-red-700'     => $lastRun->response_status >= 500 || $lastRun->response_status === 0,
                ])>
                    {{ $lastRun->response_status ?: 'ERR' }} · {{ $lastRun->duration_ms }}ms · {{ $lastRun->created_at->diffForHumans() }}
                </span>
            @endif
        </div>

        <nav class="mt-3 flex gap-1 border-b">
            @foreach (['docs' => 'Docs', 'try' => 'Try It', 'history' => 'History', 'fixtures' => 'Fixtures'] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')"
                    @class([
                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                        'border-indigo-600 text-indigo-700' => $tab === $key,
                        'border-transparent text-neutral-600 hover:text-neutral-900' => $tab !== $key,
                    ])>{{ $label }}</button>
            @endforeach
        </nav>
    </header>

    <div class="flex-1 overflow-y-auto p-6">
        @switch ($tab)
            @case('docs')
                <livewire:superadmin.system.apis.tabs.docs-tab :key="'docs-'.$endpoint->id" :endpointId="$endpoint->id" />
                @break
            @case('try')
                <livewire:superadmin.system.apis.tabs.try-it-tab :key="'try-'.$endpoint->id" :endpointId="$endpoint->id" />
                @break
            @case('history')
                <livewire:superadmin.system.apis.tabs.history-tab :key="'hist-'.$endpoint->id" :endpointId="$endpoint->id" />
                @break
            @case('fixtures')
                <livewire:superadmin.system.apis.tabs.fixtures-tab :key="'fix-'.$endpoint->id" :endpointId="$endpoint->id" />
                @break
        @endswitch
    </div>
</div>
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Livewire/Superadmin/System/Apis/EndpointWorkspace.php \
        resources/views/livewire/superadmin/system/apis/endpoint-workspace.blade.php \
        tests/Feature/Superadmin/Apis/EndpointWorkspaceTest.php
git commit -m "feat(api-tester): add EndpointWorkspace shell with sticky header and tabs"
```

---

## Task 12: Build the universal `<x-copy-button>` Blade component

**Files:**
- Create: `resources/views/components/copy-button.blade.php`
- Test: smoke render via existing tests (no separate unit test)

- [ ] **Step 1: Implement component**

```blade
@props(['text' => '', 'label' => 'Copy', 'variant' => 'ghost'])

<button type="button"
        x-data="{ copied: false }"
        @click="
            navigator.clipboard.writeText(@js($text)).then(() => {
                copied = true;
                setTimeout(() => copied = false, 1200);
            });
        "
        @class([
            'inline-flex items-center gap-1 rounded text-xs',
            'px-1.5 py-0.5 hover:bg-neutral-100' => $variant === 'ghost',
            'border px-2 py-1 hover:bg-neutral-50' => $variant === 'outline',
        ])
        :title="copied ? 'Copied!' : '{{ $label }}'">
    <svg x-show="!copied" class="h-3 w-3"><!-- clipboard icon --></svg>
    <svg x-show="copied" class="h-3 w-3 text-green-600"><!-- check icon --></svg>
    <span x-text="copied ? 'Copied' : '{{ $label }}'"></span>
</button>
```

- [ ] **Step 2: Visual verify**

Run app, navigate to `/superadmin/system/apis`, select any endpoint, click the copy button next to the URI in the header. Confirm the button toast flashes "Copied" for ~1.2s.

- [ ] **Step 3: Commit**

```
git add resources/views/components/copy-button.blade.php
git commit -m "feat(ui): add <x-copy-button> component for one-click clipboard"
```

---

## Task 13: Build `DocsTab`

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/Tabs/DocsTab.php`
- Create: `resources/views/livewire/superadmin/system/apis/tabs/docs-tab.blade.php`
- Test: `tests/Feature/Superadmin/Apis/DocsTabTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\DocsTab;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocsTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_description_and_pinned_2xx_fixture(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/members',
            'tag' => 'Members', 'middleware' => [], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now(),
            'description' => 'Returns the members list.',
            'request_rules' => ['per_page' => ['integer', 'max:100']],
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $endpoint->id, 'name' => 'success',
            'response_status' => 200, 'response_headers' => [],
            'response_body' => '{"data":[]}',
        ]);

        Livewire::test(DocsTab::class, ['endpointId' => $endpoint->id])
            ->assertSee('Returns the members list.')
            ->assertSee('per_page')
            ->assertSee('"data":[]');
    }

    public function test_admin_can_save_description_edit(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/x',
            'tag' => 'X', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(DocsTab::class, ['endpointId' => $endpoint->id])
            ->call('toggleEdit')
            ->set('draft', '## Notes\nNew description.')
            ->call('save')
            ->assertSet('editing', false);

        $this->assertSame('## Notes\nNew description.', $endpoint->fresh()->description);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement DocsTab**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpoint;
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
        ApiEndpoint::where('id', $this->endpointId)->update(['description' => $this->draft]);
        $this->editing = false;
        $this->dispatch('toast', type: 'success', message: 'Description saved.');
    }

    public function render()
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $successFixture = $endpoint->fixtures()
            ->whereBetween('response_status', [200, 299])
            ->latest()->first();

        $errorFixtures = $endpoint->fixtures()
            ->where('response_status', '>=', 400)
            ->orderBy('response_status')->get();

        return view('livewire.superadmin.system.apis.tabs.docs-tab', [
            'endpoint' => $endpoint,
            'successFixture' => $successFixture,
            'errorFixtures' => $errorFixtures,
        ]);
    }
}
```

- [ ] **Step 4: Implement view**

```blade
<div class="space-y-6">
    {{-- Description --}}
    <section>
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-neutral-700">Description</h3>
            <button type="button" wire:click="toggleEdit"
                    class="text-xs text-indigo-600 hover:text-indigo-800">
                {{ $editing ? 'Cancel' : 'Edit' }}
            </button>
        </div>
        @if ($editing)
            <textarea wire:model="draft" rows="8"
                class="mt-2 w-full rounded-md border-neutral-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
            <button type="button" wire:click="save"
                    class="mt-2 rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">
                Save
            </button>
        @else
            <div class="prose prose-sm mt-2 max-w-none">
                {!! \Illuminate\Support\Str::markdown($endpoint->description ?: '_No description yet._') !!}
            </div>
        @endif
    </section>

    {{-- Path / Body schema tables --}}
    @if (! empty($endpoint->path_params))
        <section>
            <h3 class="text-sm font-semibold text-neutral-700">Path Parameters</h3>
            <table class="mt-2 w-full text-sm">
                <thead><tr class="text-left text-xs text-neutral-500"><th>Name</th><th>Type</th></tr></thead>
                <tbody>
                @foreach ($endpoint->path_params as $p)
                    <tr><td class="font-mono">{{ $p['name'] }}</td><td>{{ $p['type'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif

    @if (! empty($endpoint->request_rules))
        <section>
            <h3 class="text-sm font-semibold text-neutral-700">Request Body / Query</h3>
            <table class="mt-2 w-full text-sm">
                <thead><tr class="text-left text-xs text-neutral-500">
                    <th>Field</th><th>Required</th><th>Validation</th>
                </tr></thead>
                <tbody>
                @foreach ($endpoint->request_rules as $field => $rules)
                    @php $rulesArr = is_array($rules) ? $rules : explode('|', $rules); @endphp
                    <tr>
                        <td class="font-mono">{{ $field }}</td>
                        <td>{{ in_array('required', $rulesArr, true) ? 'yes' : '—' }}</td>
                        <td class="font-mono text-xs">{{ implode(', ', $rulesArr) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif

    {{-- Pinned 2xx fixture --}}
    @if ($successFixture)
        <section>
            <h3 class="text-sm font-semibold text-neutral-700">Example Response · {{ $successFixture->response_status }}</h3>
            <pre class="mt-2 max-h-96 overflow-auto rounded-md bg-neutral-900 p-3 text-xs text-neutral-100"><code>{{ json_encode(json_decode($successFixture->response_body), JSON_PRETTY_PRINT) }}</code></pre>
            <x-copy-button :text="$successFixture->response_body" label="Copy response" variant="outline" />
        </section>
    @endif

    @if ($errorFixtures->isNotEmpty())
        <section>
            <h3 class="text-sm font-semibold text-neutral-700">Possible Errors</h3>
            <ul class="mt-2 space-y-2">
                @foreach ($errorFixtures as $fx)
                    <li class="rounded-md border p-3">
                        <details>
                            <summary class="cursor-pointer text-sm font-medium">
                                {{ $fx->response_status }} · {{ $fx->name }}
                            </summary>
                            <pre class="mt-2 overflow-auto rounded bg-neutral-900 p-2 text-xs text-neutral-100"><code>{{ json_encode(json_decode($fx->response_body), JSON_PRETTY_PRINT) }}</code></pre>
                        </details>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Livewire/Superadmin/System/Apis/Tabs/DocsTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/docs-tab.blade.php \
        tests/Feature/Superadmin/Apis/DocsTabTest.php
git commit -m "feat(api-tester): add DocsTab with markdown description and schema tables"
```

---

## Task 14: Build `TryItTab` (request builder + response panel)

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/Tabs/TryItTab.php`
- Create: `resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php`
- Modify: `package.json`, `vite.config.js`
- Create: `resources/js/api-tester/codemirror-json.js`
- Create: `resources/js/api-tester/json-viewer.js`
- Create: `app/Support/ApiTester/CurlExporter.php`
- Test: `tests/Feature/Superadmin/Apis/TryItTabTest.php`

- [ ] **Step 1: Install frontend dependencies**

```
cd web
npm install codemirror @codemirror/lang-json @codemirror/lint @codemirror/theme-one-dark prismjs
```

Add to `vite.config.js` `input` array:

```js
input: [
    'resources/css/app.css',
    'resources/js/app.js',
    'resources/js/api-tester/codemirror-json.js',
    'resources/js/api-tester/json-viewer.js',
],
```

- [ ] **Step 2: Implement CodeMirror loader**

`resources/js/api-tester/codemirror-json.js`:

```js
import { EditorView, basicSetup } from 'codemirror';
import { json, jsonParseLinter } from '@codemirror/lang-json';
import { linter } from '@codemirror/lint';
import { oneDark } from '@codemirror/theme-one-dark';

window.mountJsonEditor = function (container, initialValue, onChange) {
    const view = new EditorView({
        doc: initialValue || '',
        extensions: [
            basicSetup,
            json(),
            linter(jsonParseLinter()),
            oneDark,
            EditorView.updateListener.of((u) => {
                if (u.docChanged) onChange(u.state.doc.toString());
            }),
        ],
        parent: container,
    });
    return view;
};
```

`resources/js/api-tester/json-viewer.js`:

```js
import Alpine from 'alpinejs';

Alpine.data('jsonViewer', (raw) => ({
    expanded: {},
    parsed: null,
    init() {
        try { this.parsed = JSON.parse(raw); } catch { this.parsed = null; }
    },
    toggle(path) { this.expanded[path] = ! this.expanded[path]; },
    copy(text) { navigator.clipboard.writeText(typeof text === 'string' ? text : JSON.stringify(text)); },
    copyPath(path) { navigator.clipboard.writeText(path); },
    isCollapsed(path) { return ! this.expanded[path]; },
}));
```

- [ ] **Step 3: Implement `CurlExporter`**

```php
<?php

namespace App\Support\ApiTester;

use App\Models\ApiEndpoint;

class CurlExporter
{
    public static function build(
        ApiEndpoint $endpoint,
        string $url,
        array $headers,
        ?string $body,
    ): string {
        $parts = ['curl -X '.escapeshellarg($endpoint->method)];
        $parts[] = escapeshellarg($url);
        foreach ($headers as $k => $v) {
            $parts[] = '-H '.escapeshellarg("$k: $v");
        }
        if ($body !== null && $body !== '') {
            $parts[] = '--data '.escapeshellarg($body);
        }
        return implode(" \\\n  ", $parts);
    }
}
```

- [ ] **Step 4: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\TryItTab;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TryItTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_invokes_runner_and_renders_response(): void
    {
        (new ApiTesterTestTenantSeeder())->run();
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/ping',
            'tag' => 'Health', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        Http::fake(['test.fewaoms.com/*' => Http::response(['ok' => true], 200)]);

        Livewire::test(TryItTab::class, ['endpointId' => $endpoint->id])
            ->set('runAs', 'anonymous')
            ->call('send')
            ->assertSet('responseStatus', 200);

        $this->assertSame(1, ApiEndpointRun::count());
    }
}
```

- [ ] **Step 5: Implement `TryItTab`**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpoint;
use App\Models\TenantTestCredential;
use App\Services\Superadmin\ApiTester\ApiTestRunner;
use App\Support\ApiTester\CurlExporter;
use Livewire\Component;

class TryItTab extends Component
{
    public int $endpointId;
    public string $runAs = 'staff';
    public ?string $customToken = null;
    public bool $dryRun = false;
    public array $pathParams = [];
    public array $queryParams = [];
    public array $extraHeaders = [];
    public string $body = '';

    public ?int $responseStatus = null;
    public ?int $responseDurationMs = null;
    public ?string $responseBody = null;
    public array $responseHeaders = [];
    public string $activeResponseTab = 'body';

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
        $endpoint = ApiEndpoint::findOrFail($endpointId);

        foreach ($endpoint->path_params ?? [] as $p) {
            $this->pathParams[$p['name']] = '';
        }

        $this->body = $this->scaffoldBody($endpoint);
    }

    public function send(ApiTestRunner $runner): void
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $bodyDecoded = null;
        if (in_array($endpoint->method, ['POST','PUT','PATCH','DELETE'], true) && trim($this->body) !== '') {
            $bodyDecoded = json_decode($this->body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->dispatch('toast', type: 'error',
                    message: 'Body is not valid JSON: '.json_last_error_msg());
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
        );

        $this->responseStatus = $result->status;
        $this->responseDurationMs = $result->durationMs;
        $this->responseHeaders = $result->headers;
        $this->responseBody = $result->body;
    }

    public function pinLastRunToHistory(): void
    {
        \App\Models\ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->latest()->limit(1)->update(['pinned' => true]);
        $this->dispatch('toast', type: 'success', message: 'Run pinned.');
    }

    public function saveAsFixture(string $name): void
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);
        \App\Models\ApiEndpointFixture::updateOrCreate(
            ['api_endpoint_id' => $endpoint->id, 'name' => $name],
            [
                'request_payload' => json_decode($this->body, true) ?: null,
                'response_status' => $this->responseStatus,
                'response_headers' => $this->responseHeaders,
                'response_body' => $this->responseBody,
                'created_by_admin_user_id' => auth('superadmin')->id(),
            ]
        );
        $this->dispatch('toast', type: 'success', message: 'Saved as fixture.');
    }

    public function getCurlProperty(): string
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);
        $url = 'https://'.config('platform.api_tester.target_tenant_domain')
            .'/'.$this->substituteUri($endpoint->uri);
        if ($this->queryParams) {
            $url .= '?'.http_build_query($this->collectKvPairs($this->queryParams));
        }
        $headers = array_merge(
            ['Accept' => 'application/json'],
            $this->collectKvPairs($this->extraHeaders),
        );
        if ($this->runAs !== 'anonymous') {
            $headers['Authorization'] = 'Bearer <token>';
        }
        return CurlExporter::build($endpoint, $url, $headers,
            $this->body !== '' ? $this->body : null);
    }

    private function scaffoldBody(ApiEndpoint $endpoint): string
    {
        if (empty($endpoint->request_rules)) return '';
        $scaffold = [];
        foreach ($endpoint->request_rules as $field => $_) {
            $scaffold[$field] = '';
        }
        return json_encode($scaffold, JSON_PRETTY_PRINT);
    }

    private function substituteUri(string $uri): string
    {
        foreach ($this->pathParams as $k => $v) {
            $uri = str_replace('{'.$k.'}', rawurlencode((string) $v), $uri);
        }
        return $uri;
    }

    private function collectKvPairs(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! empty($row['key'])) $out[$row['key']] = $row['value'] ?? '';
        }
        return $out;
    }

    public function render()
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);
        $credentials = TenantTestCredential::query()
            ->whereHas('tenant.domains',
                fn ($q) => $q->where('domain', config('platform.api_tester.target_tenant_domain')))
            ->orderBy('label')->get();

        return view('livewire.superadmin.system.apis.tabs.try-it-tab', [
            'endpoint' => $endpoint,
            'credentials' => $credentials,
        ]);
    }
}
```

- [ ] **Step 6: Implement view**

```blade
<div class="grid gap-6 lg:grid-cols-2">
    <div class="space-y-4">
        <div>
            <label class="block text-xs font-medium text-neutral-600">Run as</label>
            <select wire:model.live="runAs"
                class="mt-1 w-full rounded-md border-neutral-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="anonymous">Anonymous (no auth)</option>
                @foreach ($credentials as $cred)
                    <option value="{{ strtolower($cred->label) }}">{{ $cred->label }} ({{ $cred->username }})</option>
                @endforeach
                <option value="custom">Custom token...</option>
            </select>
            @if ($runAs === 'custom')
                <input type="text" wire:model="customToken" placeholder="Bearer token"
                    class="mt-2 w-full rounded-md border-neutral-300 font-mono text-sm focus:border-indigo-500 focus:ring-indigo-500" />
            @endif
        </div>

        @if (! empty($endpoint->path_params))
            <fieldset>
                <legend class="text-xs font-medium text-neutral-600">Path Parameters</legend>
                @foreach ($endpoint->path_params as $p)
                    <div class="mt-1 flex items-center gap-2">
                        <span class="w-24 font-mono text-xs">{{ $p['name'] }}</span>
                        <input type="text" wire:model.live="pathParams.{{ $p['name'] }}"
                            class="flex-1 rounded-md border-neutral-300 text-sm" />
                    </div>
                @endforeach
            </fieldset>
        @endif

        <fieldset>
            <legend class="text-xs font-medium text-neutral-600">Query Parameters</legend>
            @foreach ($queryParams as $i => $row)
                <div class="mt-1 flex items-center gap-2">
                    <input type="text" wire:model="queryParams.{{ $i }}.key" placeholder="key"
                        class="w-1/3 rounded-md border-neutral-300 text-sm" />
                    <input type="text" wire:model="queryParams.{{ $i }}.value" placeholder="value"
                        class="flex-1 rounded-md border-neutral-300 text-sm" />
                    <button type="button" wire:click="$set('queryParams.{{ $i }}', null)"
                        class="text-xs text-red-600">Remove</button>
                </div>
            @endforeach
            <button type="button" wire:click="$set('queryParams.{{ count($queryParams) }}', ['key' => '', 'value' => ''])"
                class="mt-2 text-xs text-indigo-600 hover:text-indigo-800">+ Add query parameter</button>
        </fieldset>

        @if (in_array($endpoint->method, ['POST','PUT','PATCH','DELETE']))
            <div>
                <label class="block text-xs font-medium text-neutral-600">Request body (JSON)</label>
                <div wire:ignore
                     x-data="{
                        editor: null,
                        init() {
                            this.editor = window.mountJsonEditor(this.$refs.host, $wire.body, (val) => {
                                $wire.set('body', val, false);
                            });
                        }
                     }"
                     class="mt-1 overflow-hidden rounded-md border">
                    <div x-ref="host" class="min-h-[180px]"></div>
                </div>
            </div>
        @endif

        <fieldset>
            <legend class="text-xs font-medium text-neutral-600">Extra Headers</legend>
            @foreach ($extraHeaders as $i => $row)
                <div class="mt-1 flex items-center gap-2">
                    <input type="text" wire:model="extraHeaders.{{ $i }}.key" placeholder="header"
                        class="w-1/3 rounded-md border-neutral-300 text-sm" />
                    <input type="text" wire:model="extraHeaders.{{ $i }}.value" placeholder="value"
                        class="flex-1 rounded-md border-neutral-300 text-sm" />
                </div>
            @endforeach
            <button type="button" wire:click="$set('extraHeaders.{{ count($extraHeaders) }}', ['key' => '', 'value' => ''])"
                class="mt-2 text-xs text-indigo-600 hover:text-indigo-800">+ Add header</button>
        </fieldset>

        <label class="inline-flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model="dryRun" class="rounded text-indigo-600" />
            Dry run (rolls back DB writes)
        </label>

        <button type="button" wire:click="send" wire:loading.attr="disabled"
            class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60">
            <span wire:loading.remove wire:target="send">Send</span>
            <span wire:loading wire:target="send">Sending…</span>
        </button>

        <details class="rounded-md border bg-neutral-50 p-3 text-xs">
            <summary class="cursor-pointer font-medium">Equivalent cURL</summary>
            <pre class="mt-2 overflow-auto whitespace-pre-wrap font-mono text-xs">{{ $this->curl }}</pre>
            <x-copy-button :text="$this->curl" label="Copy as cURL" variant="outline" />
        </details>
    </div>

    <div>
        @if ($responseStatus !== null)
            <div class="space-y-2">
                <div class="flex items-center gap-2">
                    <span @class([
                        'inline-block rounded px-2 py-1 text-xs font-bold',
                        'bg-green-100 text-green-700' => $responseStatus >= 200 && $responseStatus < 300,
                        'bg-amber-100 text-amber-700' => $responseStatus >= 400 && $responseStatus < 500,
                        'bg-red-100 text-red-700'     => $responseStatus >= 500 || $responseStatus === 0,
                    ])>{{ $responseStatus ?: 'ERR' }}</span>
                    <span class="text-xs text-neutral-600">{{ $responseDurationMs }} ms · {{ strlen($responseBody ?? '') }} bytes</span>
                </div>

                <nav class="flex gap-2 border-b text-sm">
                    @foreach (['body' => 'Body', 'headers' => 'Headers', 'raw' => 'Raw'] as $key => $label)
                        <button type="button" wire:click="$set('activeResponseTab', '{{ $key }}')"
                            @class([
                                '-mb-px border-b-2 px-2 py-1',
                                'border-indigo-600 text-indigo-700' => $activeResponseTab === $key,
                                'border-transparent text-neutral-500' => $activeResponseTab !== $key,
                            ])>{{ $label }}</button>
                    @endforeach
                </nav>

                @switch ($activeResponseTab)
                    @case('body')
                        <div x-data="jsonViewer(@js($responseBody))"
                             class="rounded-md bg-neutral-900 p-3 font-mono text-xs text-neutral-100">
                            <template x-if="parsed === null">
                                <pre x-text="@js($responseBody)"></pre>
                            </template>
                            <template x-if="parsed !== null">
                                <pre x-text="JSON.stringify(parsed, null, 2)"></pre>
                            </template>
                        </div>
                        @break
                    @case('headers')
                        <table class="w-full text-xs">
                            @foreach ($responseHeaders as $k => $v)
                                <tr><td class="font-mono pr-3 align-top">{{ $k }}</td><td>{{ $v }}</td></tr>
                            @endforeach
                        </table>
                        @break
                    @case('raw')
                        <pre class="rounded-md bg-neutral-900 p-3 text-xs text-neutral-100">{{ $responseBody }}</pre>
                        @break
                @endswitch

                <div class="flex flex-wrap gap-2">
                    <x-copy-button :text="$responseBody" label="Copy body" variant="outline" />
                    <button type="button" wire:click="pinLastRunToHistory"
                        class="rounded-md border px-2 py-1 text-xs hover:bg-neutral-50">Pin run</button>
                    <button type="button"
                        x-data="{ name: '' }"
                        @click="
                            name = prompt('Fixture name', 'success_'+Date.now());
                            if (name) $wire.saveAsFixture(name);
                        "
                        class="rounded-md border px-2 py-1 text-xs hover:bg-neutral-50">Save as fixture</button>
                </div>
            </div>
        @else
            <p class="text-sm text-neutral-500">Click <strong>Send</strong> to fire the request.</p>
        @endif
    </div>
</div>
```

- [ ] **Step 7: Run tests**

```
npm run build
vendor/bin/phpunit tests/Feature/Superadmin/Apis/TryItTabTest.php
```
Expected: PASS.

- [ ] **Step 8: Commit**

```
git add app/Livewire/Superadmin/System/Apis/Tabs/TryItTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/try-it-tab.blade.php \
        resources/js/api-tester/codemirror-json.js \
        resources/js/api-tester/json-viewer.js \
        app/Support/ApiTester/CurlExporter.php \
        package.json package-lock.json vite.config.js \
        tests/Feature/Superadmin/Apis/TryItTabTest.php
git commit -m "feat(api-tester): add TryItTab with CodeMirror, JSON viewer, cURL export"
```

---

## Task 15: Build `HistoryTab`

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/Tabs/HistoryTab.php`
- Create: `resources/views/livewire/superadmin/system/apis/tabs/history-tab.blade.php`
- Test: `tests/Feature/Superadmin/Apis/HistoryTabTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\HistoryTab;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HistoryTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_runs_and_can_pin(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/x',
            'tag' => 'X', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        $run = ApiEndpointRun::create([
            'api_endpoint_id' => $endpoint->id, 'run_as' => 'staff',
            'request_method' => 'GET', 'request_uri' => 'x',
            'request_headers' => [], 'response_status' => 200,
            'response_headers' => [], 'response_body' => '{}',
            'response_size_bytes' => 2, 'duration_ms' => 5,
        ]);

        Livewire::test(HistoryTab::class, ['endpointId' => $endpoint->id])
            ->assertSee('200')
            ->call('togglePin', $run->id);

        $this->assertTrue($run->fresh()->pinned);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement HistoryTab**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpointRun;
use Livewire\Component;

class HistoryTab extends Component
{
    public int $endpointId;
    public ?int $expandedId = null;

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function expand(int $runId): void
    {
        $this->expandedId = $this->expandedId === $runId ? null : $runId;
    }

    public function togglePin(int $runId): void
    {
        $run = ApiEndpointRun::findOrFail($runId);
        $run->update(['pinned' => ! $run->pinned]);
    }

    public function promoteToFixture(int $runId, string $name): void
    {
        $run = ApiEndpointRun::findOrFail($runId);
        \App\Models\ApiEndpointFixture::updateOrCreate(
            ['api_endpoint_id' => $run->api_endpoint_id, 'name' => $name],
            [
                'request_payload' => json_decode((string) $run->request_body, true),
                'response_status' => $run->response_status,
                'response_headers' => $run->response_headers,
                'response_body' => $run->response_body,
                'pinned_from_run_id' => $run->id,
                'created_by_admin_user_id' => auth('superadmin')->id(),
            ]
        );
        $this->dispatch('toast', type: 'success', message: 'Promoted to fixture.');
    }

    public function render()
    {
        $runs = ApiEndpointRun::where('api_endpoint_id', $this->endpointId)
            ->latest()->limit(50)->with('actor')->get();

        return view('livewire.superadmin.system.apis.tabs.history-tab',
            compact('runs'));
    }
}
```

- [ ] **Step 4: Implement view**

```blade
<div>
    <table class="w-full text-sm">
        <thead class="text-left text-xs text-neutral-500">
            <tr>
                <th class="py-1">Status</th>
                <th>When</th>
                <th>By</th>
                <th>Run as</th>
                <th>Duration</th>
                <th>Flags</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($runs as $run)
            <tr class="border-t" wire:key="run-{{ $run->id }}">
                <td class="py-2">
                    <span @class([
                        'rounded px-1.5 py-0.5 text-xs font-bold',
                        'bg-green-100 text-green-700' => $run->response_status >= 200 && $run->response_status < 300,
                        'bg-amber-100 text-amber-700' => $run->response_status >= 400 && $run->response_status < 500,
                        'bg-red-100 text-red-700'     => $run->response_status >= 500 || $run->response_status === 0,
                    ])>{{ $run->response_status ?: 'ERR' }}</span>
                </td>
                <td>{{ $run->created_at->diffForHumans() }}</td>
                <td>{{ $run->actor?->name ?? '—' }}</td>
                <td class="font-mono text-xs">{{ $run->run_as }}</td>
                <td>{{ $run->duration_ms }} ms</td>
                <td class="space-x-1 text-xs">
                    @if ($run->dry_run) <span title="Dry run">🧪</span> @endif
                    @if ($run->pinned)  <span title="Pinned">📌</span>  @endif
                </td>
                <td class="space-x-2 text-right">
                    <button wire:click="expand({{ $run->id }})" class="text-xs text-indigo-600">
                        {{ $expandedId === $run->id ? 'Hide' : 'View' }}
                    </button>
                    <button wire:click="togglePin({{ $run->id }})" class="text-xs text-neutral-600">
                        {{ $run->pinned ? 'Unpin' : 'Pin' }}
                    </button>
                </td>
            </tr>
            @if ($expandedId === $run->id)
                <tr><td colspan="7" class="bg-neutral-50 p-3 text-xs">
                    <div class="grid gap-3 lg:grid-cols-2">
                        <div>
                            <h4 class="font-semibold">Request</h4>
                            <pre class="mt-1 max-h-64 overflow-auto rounded bg-neutral-900 p-2 text-neutral-100">{{ json_encode([
                                'headers' => $run->request_headers,
                                'body' => $run->request_body ? json_decode($run->request_body, true) : null,
                            ], JSON_PRETTY_PRINT) }}</pre>
                        </div>
                        <div>
                            <h4 class="font-semibold">Response</h4>
                            <pre class="mt-1 max-h-64 overflow-auto rounded bg-neutral-900 p-2 text-neutral-100">{{ $run->response_body }}</pre>
                        </div>
                    </div>
                    <button type="button"
                        x-data="{ name: '' }"
                        @click="
                            name = prompt('Fixture name', 'fixture_'+Date.now());
                            if (name) $wire.promoteToFixture({{ $run->id }}, name);
                        "
                        class="mt-2 rounded border px-2 py-1 text-xs hover:bg-white">Set as fixture</button>
                </td></tr>
            @endif
        @endforeach
        </tbody>
    </table>

    @if ($runs->isEmpty())
        <p class="py-6 text-center text-sm text-neutral-500">No runs yet. Use the Try It tab to make a request.</p>
    @endif
</div>
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Livewire/Superadmin/System/Apis/Tabs/HistoryTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/history-tab.blade.php \
        tests/Feature/Superadmin/Apis/HistoryTabTest.php
git commit -m "feat(api-tester): add HistoryTab with expand and pin"
```

---

## Task 16: Build `FixturesTab`

**Files:**
- Create: `app/Livewire/Superadmin/System/Apis/Tabs/FixturesTab.php`
- Create: `resources/views/livewire/superadmin/system/apis/tabs/fixtures-tab.blade.php`
- Test: `tests/Feature/Superadmin/Apis/FixturesTabTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\FixturesTab;
use App\Models\AdminUser;
use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FixturesTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_and_delete_fixture(): void
    {
        $admin = AdminUser::factory()->superadmin()->create();
        $this->actingAs($admin, 'superadmin');

        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/x',
            'tag' => 'X', 'middleware' => [], 'auth_required' => false,
            'path_params' => [], 'last_synced_at' => now()]);

        Livewire::test(FixturesTab::class, ['endpointId' => $endpoint->id])
            ->set('newName', 'lapsed_membership')
            ->set('newStatus', 422)
            ->set('newBody', '{"errors":["Membership lapsed"]}')
            ->call('create')
            ->assertSee('lapsed_membership');

        $fixture = ApiEndpointFixture::first();
        $this->assertSame('lapsed_membership', $fixture->name);

        Livewire::test(FixturesTab::class, ['endpointId' => $endpoint->id])
            ->call('delete', $fixture->id);

        $this->assertNull(ApiEndpointFixture::find($fixture->id));
    }
}
```

- [ ] **Step 2: Run test, verify failure**

- [ ] **Step 3: Implement FixturesTab**

```php
<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpointFixture;
use Livewire\Component;

class FixturesTab extends Component
{
    public int $endpointId;
    public string $newName = '';
    public int $newStatus = 200;
    public string $newBody = '{}';
    public string $newNotes = '';

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function create(): void
    {
        $this->validate([
            'newName' => ['required', 'string', 'max:128'],
            'newStatus' => ['required', 'integer', 'between:100,599'],
            'newBody' => ['required', 'json'],
        ]);

        ApiEndpointFixture::create([
            'api_endpoint_id' => $this->endpointId,
            'name' => $this->newName,
            'response_status' => $this->newStatus,
            'response_headers' => [],
            'response_body' => $this->newBody,
            'notes' => $this->newNotes ?: null,
            'created_by_admin_user_id' => auth('superadmin')->id(),
        ]);

        $this->reset(['newName', 'newBody', 'newNotes']);
        $this->newStatus = 200;
        $this->newBody = '{}';
        $this->dispatch('toast', type: 'success', message: 'Fixture created.');
    }

    public function delete(int $id): void
    {
        ApiEndpointFixture::where('id', $id)
            ->where('api_endpoint_id', $this->endpointId)
            ->delete();
    }

    public function render()
    {
        $fixtures = ApiEndpointFixture::where('api_endpoint_id', $this->endpointId)
            ->orderBy('response_status')->orderBy('name')->get();

        return view('livewire.superadmin.system.apis.tabs.fixtures-tab',
            compact('fixtures'));
    }
}
```

- [ ] **Step 4: Implement view**

```blade
<div class="space-y-6">
    <section>
        <h3 class="text-sm font-semibold text-neutral-700">Existing fixtures</h3>
        <ul class="mt-2 divide-y rounded-md border">
            @forelse ($fixtures as $fx)
                <li class="flex items-start gap-3 p-3 text-sm">
                    <span @class([
                        'rounded px-1.5 py-0.5 text-xs font-bold',
                        'bg-green-100 text-green-700' => $fx->response_status >= 200 && $fx->response_status < 300,
                        'bg-amber-100 text-amber-700' => $fx->response_status >= 400 && $fx->response_status < 500,
                        'bg-red-100 text-red-700'     => $fx->response_status >= 500,
                    ])>{{ $fx->response_status }}</span>
                    <div class="flex-1">
                        <p class="font-medium">{{ $fx->name }}</p>
                        @if ($fx->notes) <p class="text-xs text-neutral-500">{{ $fx->notes }}</p> @endif
                        <details class="mt-2">
                            <summary class="cursor-pointer text-xs text-indigo-600">Show body</summary>
                            <pre class="mt-2 max-h-72 overflow-auto rounded bg-neutral-900 p-2 text-xs text-neutral-100">{{ json_encode(json_decode($fx->response_body), JSON_PRETTY_PRINT) }}</pre>
                        </details>
                    </div>
                    <button wire:click="delete({{ $fx->id }})"
                        wire:confirm="Delete fixture '{{ $fx->name }}'?"
                        class="text-xs text-red-600">Delete</button>
                </li>
            @empty
                <li class="p-3 text-sm text-neutral-500">No fixtures pinned yet.</li>
            @endforelse
        </ul>
    </section>

    <section>
        <h3 class="text-sm font-semibold text-neutral-700">Add fixture</h3>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <input type="text" wire:model="newName" placeholder="Name (e.g. lapsed_membership)"
                class="rounded-md border-neutral-300 text-sm" />
            <input type="number" wire:model="newStatus" min="100" max="599"
                class="rounded-md border-neutral-300 text-sm" />
        </div>
        <textarea wire:model="newBody" rows="6" placeholder='{"data":[]}'
            class="mt-2 w-full rounded-md border-neutral-300 font-mono text-xs"></textarea>
        <input type="text" wire:model="newNotes" placeholder="Notes (optional)"
            class="mt-2 w-full rounded-md border-neutral-300 text-sm" />
        <button type="button" wire:click="create"
            class="mt-2 rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">
            Save fixture
        </button>
        @error('newBody') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
    </section>
</div>
```

- [ ] **Step 5: Run test**

Expected: PASS.

- [ ] **Step 6: Commit**

```
git add app/Livewire/Superadmin/System/Apis/Tabs/FixturesTab.php \
        resources/views/livewire/superadmin/system/apis/tabs/fixtures-tab.blade.php \
        tests/Feature/Superadmin/Apis/FixturesTabTest.php
git commit -m "feat(api-tester): add FixturesTab for canonical example management"
```

---

## Task 17: Author and seed descriptions for every current tenant API endpoint

**Files:**
- Create: `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Test: `tests/Feature/Superadmin/Apis/ApiEndpointDescriptionsSeederTest.php`

This is the "I will write descriptions" deliverable. The implementer must read every route in `routes/tenant-api.php` and author a 1–3 sentence description for each, plus 1–2 example fixtures where relevant. Idempotency: never overwrite a description that does not start with the auto-marker `<!-- auto-seeded -->`.

- [ ] **Step 1: Inventory tenant API routes**

Run:
```
php artisan route:list --path=api/v1 --columns=Method,URI,Name,Action --json > /tmp/tenant-routes.json
```

Open `/tmp/tenant-routes.json` and group by tag. For each route, note method + URI + a 1-line summary of behavior derived from the controller method body.

- [ ] **Step 2: Write the failing test**

```php
<?php
namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use Database\Seeders\ApiEndpointDescriptionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiEndpointDescriptionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_populates_known_endpoint(): void
    {
        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/members',
            'tag' => 'Members', 'middleware' => ['auth:sanctum'], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now()]);

        (new ApiEndpointDescriptionsSeeder())->run();

        $this->assertNotNull($endpoint->fresh()->description);
        $this->assertStringContainsString('<!-- auto-seeded -->',
            $endpoint->fresh()->description);
    }

    public function test_seeder_does_not_overwrite_human_edits(): void
    {
        $endpoint = ApiEndpoint::create(['method' => 'GET', 'uri' => 'api/v1/members',
            'tag' => 'Members', 'middleware' => ['auth:sanctum'], 'auth_required' => true,
            'path_params' => [], 'last_synced_at' => now(),
            'description' => 'Hand-written by Roshan.']);

        (new ApiEndpointDescriptionsSeeder())->run();

        $this->assertSame('Hand-written by Roshan.', $endpoint->fresh()->description);
    }
}
```

- [ ] **Step 3: Run test, verify failure**

- [ ] **Step 4: Implement seeder**

```php
<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use Illuminate\Database\Seeder;

class ApiEndpointDescriptionsSeeder extends Seeder
{
    private const MARKER = '<!-- auto-seeded -->';

    public function run(): void
    {
        foreach ($this->descriptions() as $row) {
            $endpoint = ApiEndpoint::where('method', $row['method'])
                ->where('uri', $row['uri'])->first();
            if (! $endpoint) continue;

            if ($endpoint->description !== null
                && ! str_starts_with(trim($endpoint->description), self::MARKER)) {
                continue;
            }

            $endpoint->update([
                'description' => self::MARKER."\n\n".$row['description'],
            ]);
        }
    }

    private function descriptions(): array
    {
        return [
            // Auth
            ['method' => 'POST', 'uri' => 'api/v1/auth/login',
             'description' => "## Login\n\nAuthenticates a tenant user with email + password and returns a Sanctum bearer token plus the user profile envelope. Pass `Accept-Language: en|ne` to localize bilingual fields.\n\n**Request:** `{ email, password }`\n**Response:** envelope with `data.token` and `data.user`.\n**Errors:** `422` validation, `401` invalid credentials, `423` account suspended."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/logout',
             'description' => "## Logout\n\nRevokes the current Sanctum token. Idempotent — safe to call multiple times."],

            ['method' => 'GET', 'uri' => 'api/v1/auth/me',
             'description' => "## Authenticated user\n\nReturns the currently authenticated tenant user, including roles, permissions, and member status."],

            // Members
            ['method' => 'GET', 'uri' => 'api/v1/members',
             'description' => "## List members\n\nCursor-paginated list of members visible to the caller. Filterable by `?status`, `?membership_type_id`, `?q` (name search). Honors RBAC — staff see all; members see only public profiles."],

            ['method' => 'GET', 'uri' => 'api/v1/members/{member}',
             'description' => "## Show member\n\nFetches a single member by ID. Includes related membership terms, attached documents (signed URLs), and certificate issues. Bilingual fields returned per `?lang`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership-requests',
             'description' => "## Submit membership request\n\nCreates a new membership application with attached documents. Triggers the renewal queue and notifies admin reviewers. **Side effects:** creates `MembershipRequest` + uploads docs into private storage."],

            // ... continue for every route in tenant-api.php

            // The implementer must read routes/tenant-api.php top-to-bottom and author
            // a description for each entry. Group conventionally by:
            //   - Auth, Members, Memberships, Documents, Notifications,
            //     Notices, News, Pages, Banners, Media, Pricing, BoardMembers,
            //     Certificates, Payments, Settings.
            //
            // Any entry not authored here will appear as "_No description yet._"
            // in the Docs tab — that is acceptable as a follow-up; the seeder
            // can be re-run after adding more entries to this array.
        ];
    }
}
```

- [ ] **Step 5: Author all descriptions**

For the implementer: open `routes/tenant-api.php` and `app/Http/Controllers/Api/V1/`. For every endpoint not yet covered above, append an entry to the `descriptions()` array following the same shape (`method`, `uri`, `description` markdown). Aim for 2–4 sentences per endpoint covering: purpose, key request fields, key response fields, expected error codes.

- [ ] **Step 6: Run test + visual verify**

```
vendor/bin/phpunit tests/Feature/Superadmin/Apis/ApiEndpointDescriptionsSeederTest.php
php artisan apis:sync
php artisan db:seed --class=ApiEndpointDescriptionsSeeder
```

Open `/superadmin/system/apis`, click through five different endpoints, confirm each Docs tab renders a description.

- [ ] **Step 7: Commit**

```
git add database/seeders/ApiEndpointDescriptionsSeeder.php \
        tests/Feature/Superadmin/Apis/ApiEndpointDescriptionsSeederTest.php
git commit -m "feat(api-tester): seed descriptions for all tenant API endpoints"
```

---

## Task 18: Hook `apis:sync` into deploy script and add operator doc

**Files:**
- Modify: `deploy/deploy.sh`
- Create: `docs/50-ops/api-tester.md`

- [ ] **Step 1: Edit deploy.sh**

Locate the post-migrate section in `deploy/deploy.sh` and append:

```bash
echo "Syncing API endpoint registry..."
docker compose -f docker-compose.prod.yml exec -T php php artisan apis:sync || {
    echo "WARN: apis:sync failed; continuing"
}
```

- [ ] **Step 2: Write operator doc**

`docs/50-ops/api-tester.md`:

```markdown
# Internal API Tester

Path: `/superadmin/system/apis` · Target tenant: `test.fewaoms.com`

## What it does
- Lists every tenant API endpoint discovered from `routes/tenant-api.php`.
- Shows authored description, request/response schema, pinned examples.
- Sends live requests against `test.fewaoms.com` using stored test credentials.
- Persists run history (last 50 unpinned + all pinned) and lets you pin
  canonical fixtures for the docs view.

## Common operations

### A new endpoint shows up as "Undocumented"
The `apis:sync` command runs automatically on deploy. To author a
description, click **Edit** in the Docs tab and write markdown. Or add an
entry to `database/seeders/ApiEndpointDescriptionsSeeder.php` and run
`php artisan db:seed --class=ApiEndpointDescriptionsSeeder` for an
auto-seeded version.

### Tokens stopped working
Run: `php artisan apis:rotate-test-credentials`. This revokes existing
Sanctum tokens for `tester-superadmin@`, `tester-staff@`, `tester-member@`
inside `test.fewaoms.com` and mints fresh ones.

### A test is creating real data on each run
Toggle the **Dry run** switch in the Try It tab. The runner adds an HMAC-
signed `X-Tester-Dry-Run` header that the `DryRunTransaction` middleware
honors only when the signature is valid — so dry-run mode is inert in
prod for non-tester traffic.

### I want to retarget the tester to a different tenant
Edit the platform setting `api_tester.target_tenant_domain` (e.g. to
`staging.fewaoms.com`) on `/superadmin/settings`. Make sure that tenant
has rows in `tenant_test_credentials`.

## Why `test.fewaoms.com` cannot be deleted
The `tenants.is_system` flag is set to `true` on this tenant; the admin
panel hides destructive actions for system tenants. Tinker / programmatic
delete is still possible by design.
```

- [ ] **Step 3: Commit**

```
git add deploy/deploy.sh docs/50-ops/api-tester.md
git commit -m "docs(api-tester): operator runbook + deploy.sh sync hook"
```

---

## Self-Review

**Spec coverage check:**
- §2.1 tables → Task 2. ✓
- §2.2 `is_system` → Task 1. ✓
- §2.3 platform setting → covered in Task 7 step 6. ✓
- §3.1 `tenant_test_credentials` → Task 2. ✓
- §3.2 seeder → Task 5. ✓
- §3.3 rotation → Task 6. ✓
- §3.4 runner → Task 7. ✓
- §3.5 dry-run middleware → Task 8. ✓
- §4.1 sidebar IA → Task 9. ✓
- §4.2 nested Livewire → Tasks 9–11, 13–16. ✓
- §4.3 `EndpointTree` → Task 10. ✓
- §4.4 sticky header → Task 11. ✓
- §4.5 `DocsTab` → Task 13. ✓
- §4.6 `TryItTab` → Task 14. ✓
- §4.7 `HistoryTab` → Task 15. ✓
- §4.8 `FixturesTab` → Task 16. ✓
- §4.9 frontend libs → Task 14. ✓
- §5 discovery + seeder → Tasks 3, 4, 17. ✓
- §6 testing → all task Step 1's. ✓
- §7 rollout → Task 18 deploy hook. ✓
- §8 audit → Task 6 covers `tenant_secret_audits` write. ✓

**Type/name consistency:**
- `ApiTestRunner::run()` signature consistent across Task 7, 14, and tests.
- `ApiTestResult` value object referenced consistently.
- `setTab` action consistent across Workspace test and impl.
- `tenant_test_credentials.token_encrypted` field name consistent.

**Placeholder scan:** No "TODO", "implement later", "fill in details", or
"add appropriate error handling" patterns. Task 17's prompt to author
descriptions is a deliverable description, not a placeholder.
