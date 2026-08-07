# Tenant Files & Secrets — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Spec:** [../specs/2026-05-08-tenant-files-secrets-design.md](../specs/2026-05-08-tenant-files-secrets-design.md)

**Goal:** Build per-tenant secrets (encrypted in central DB) + per-tenant asset files (public/private disks with semantic paths) + signed URL serving + provisioning gate + quota enforcement + deletion cleanup, with zero CI/CD changes.

**Architecture:** Secrets live encrypted in `tenants.data->secrets` and are materialized to ephemeral tmpfiles when SDKs need a path. Files use the existing `public`/`private` disks already wired in `FilesystemTenancyBootstrapper`. Public files served via existing nginx `/storage/` alias. Private files via HMAC-signed token controller. Quota tracked via observer on `tenants.storage_used_bytes`. All secret mutations audited to a central-DB table.

**Tech Stack:** Laravel 11, stancl/tenancy v3, Livewire 3, MySQL 8, PHPUnit (with `Tests\Concerns\RefreshTwoDatabases`), Sanctum.

---

## Phase 0: Setup

### Task 0.1: Branch and dependencies

**Files:** none (pre-flight)

- [ ] **Step 1: Create implementation branch off current**

```bash
git checkout -b feat/phase-3-tenant-files-secrets
```

- [ ] **Step 2: Verify test suite runs green on baseline**

Run: `php artisan test --testsuite=Unit`
Expected: PASS (or note pre-existing failures so they're not blamed on us)

- [ ] **Step 3: Confirm tenant test infrastructure works**

Run: `php artisan test tests/Feature/Superadmin/AnalyticsPageTest.php`
Expected: PASS — confirms `RefreshTwoDatabases` and central+tenant DBs are configured.

---

## Phase 1: Audit infrastructure

### Task 1.1: `tenant_secret_audits` migration (central DB)

**Files:**
- Create: `database/migrations/2026_05_08_100000_create_tenant_secret_audits_table.php`

- [ ] **Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->create('tenant_secret_audits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('tenant_id')->index();
            $table->string('secret_key', 128);
            $table->enum('action', ['create', 'update', 'delete', 'purge', 'read']);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 64)->nullable();
            $table->char('sha256_before', 64)->nullable();
            $table->char('sha256_after', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['actor_id', 'actor_type']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_secret_audits');
    }
};
```

- [ ] **Step 2: Run the migration**

Run: `php artisan migrate --database=central`
Expected: `INFO  Running migrations.` followed by the new migration name and `DONE`.

- [ ] **Step 3: Commit**

```bash
git add database/migrations/2026_05_08_100000_create_tenant_secret_audits_table.php
git commit -m "feat(tenancy): add tenant_secret_audits central-DB table"
```

### Task 1.2: `TenantSecretAudit` model

**Files:**
- Create: `app/Models/TenantSecretAudit.php`
- Test: `tests/Unit/Models/TenantSecretAuditTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_writes_a_row_with_hashed_values(): void
    {
        $tenant = Tenant::create(['id' => '11111111-1111-1111-1111-111111111111', 'name' => 'Acme', 'slug' => 'acme']);

        $row = TenantSecretAudit::log(
            tenant: $tenant,
            key: 'fcm.service_account_json',
            action: 'create',
            actorId: 42,
            actorType: 'superadmin',
            valueBefore: null,
            valueAfter: '{"key":"value"}',
            ip: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        $this->assertNotNull($row->id);
        $this->assertSame($tenant->id, $row->tenant_id);
        $this->assertSame('fcm.service_account_json', $row->secret_key);
        $this->assertSame('create', $row->action);
        $this->assertNull($row->sha256_before);
        $this->assertSame(hash('sha256', '{"key":"value"}'), $row->sha256_after);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=TenantSecretAuditTest`
Expected: FAIL — `TenantSecretAudit not found`.

- [ ] **Step 3: Write the model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSecretAudit extends Model
{
    protected $connection = 'central';
    protected $table = 'tenant_secret_audits';
    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'secret_key', 'action',
        'actor_id', 'actor_type',
        'sha256_before', 'sha256_after',
        'ip', 'user_agent', 'created_at',
    ];

    public static function log(
        Tenant $tenant,
        string $key,
        string $action,
        ?int $actorId = null,
        ?string $actorType = null,
        ?string $valueBefore = null,
        ?string $valueAfter = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): self {
        return self::create([
            'tenant_id' => $tenant->id,
            'secret_key' => $key,
            'action' => $action,
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'sha256_before' => $valueBefore !== null ? hash('sha256', $valueBefore) : null,
            'sha256_after' => $valueAfter !== null ? hash('sha256', $valueAfter) : null,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=TenantSecretAuditTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models/TenantSecretAudit.php tests/Unit/Models/TenantSecretAuditTest.php
git commit -m "feat(tenancy): TenantSecretAudit model with hashed before/after"
```

---

## Phase 2: Tenant secret API

### Task 2.1: `setSecret` / `getSecret` / `hasSecret` / `forgetSecret` on Tenant model

**Files:**
- Modify: `app/Models/Tenant.php`
- Test: `tests/Unit/Models/TenantSecretApiTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Support\Facades\Crypt;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretApiTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): Tenant
    {
        return Tenant::create(['id' => '22222222-2222-2222-2222-222222222222', 'name' => 'Beta', 'slug' => 'beta']);
    }

    public function test_set_and_get_secret_round_trips(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'fewaoms-beta');
        $t->refresh();
        $this->assertSame('fewaoms-beta', $t->getSecret('fcm.project_id'));
    }

    public function test_set_secret_stores_encrypted_payload(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'fewaoms-beta');
        $raw = $t->refresh()->data['secrets']['fcm.project_id'];
        $this->assertNotSame('fewaoms-beta', $raw);
        $this->assertSame('fewaoms-beta', Crypt::decryptString($raw));
    }

    public function test_has_secret_reports_presence(): void
    {
        $t = $this->tenant();
        $this->assertFalse($t->hasSecret('fcm.project_id'));
        $t->setSecret('fcm.project_id', 'x');
        $this->assertTrue($t->refresh()->hasSecret('fcm.project_id'));
    }

    public function test_forget_secret_removes_and_audits(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'x');
        $t->forgetSecret('fcm.project_id');
        $this->assertFalse($t->refresh()->hasSecret('fcm.project_id'));
        $this->assertSame(2, TenantSecretAudit::query()->where('tenant_id', $t->id)->count());
    }

    public function test_get_secret_returns_null_when_missing(): void
    {
        $this->assertNull($this->tenant()->getSecret('does.not.exist'));
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=TenantSecretApiTest`
Expected: FAIL — methods undefined.

- [ ] **Step 3: Implement helpers on `app/Models/Tenant.php`**

Add these methods at the end of the `Tenant` class (before the closing `}`):

```php
public function setSecret(string $key, string $value): void
{
    $data = $this->data ?? [];
    $secrets = $data['secrets'] ?? [];
    $oldEncrypted = $secrets[$key] ?? null;
    $oldDecrypted = $oldEncrypted ? \Illuminate\Support\Facades\Crypt::decryptString($oldEncrypted) : null;
    $secrets[$key] = \Illuminate\Support\Facades\Crypt::encryptString($value);
    $data['secrets'] = $secrets;
    $this->data = $data;
    $this->save();

    TenantSecretAudit::log(
        tenant: $this,
        key: $key,
        action: $oldEncrypted ? 'update' : 'create',
        actorId: optional(auth('superadmin')->user())->id,
        actorType: 'superadmin',
        valueBefore: $oldDecrypted,
        valueAfter: $value,
        ip: request()?->ip(),
        userAgent: request()?->userAgent(),
    );
}

public function getSecret(string $key): ?string
{
    $encrypted = ($this->data['secrets'] ?? [])[$key] ?? null;
    return $encrypted ? \Illuminate\Support\Facades\Crypt::decryptString($encrypted) : null;
}

public function hasSecret(string $key): bool
{
    return isset(($this->data['secrets'] ?? [])[$key]);
}

public function forgetSecret(string $key): void
{
    if (! $this->hasSecret($key)) {
        return;
    }
    $oldDecrypted = $this->getSecret($key);
    $data = $this->data ?? [];
    $secrets = $data['secrets'] ?? [];
    unset($secrets[$key]);
    $data['secrets'] = $secrets;
    $this->data = $data;
    $this->save();

    TenantSecretAudit::log(
        tenant: $this,
        key: $key,
        action: 'delete',
        actorId: optional(auth('superadmin')->user())->id,
        actorType: 'superadmin',
        valueBefore: $oldDecrypted,
        valueAfter: null,
        ip: request()?->ip(),
        userAgent: request()?->userAgent(),
    );
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=TenantSecretApiTest`
Expected: PASS (5 assertions across 5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Models/Tenant.php tests/Unit/Models/TenantSecretApiTest.php
git commit -m "feat(tenancy): Tenant::setSecret/getSecret/hasSecret/forgetSecret + audits"
```

---

## Phase 3: Materializer + FCM integration

### Task 3.1: `TenantSecretFile` materializer

**Files:**
- Create: `app/Support/Tenancy/TenantSecretFile.php`
- Test: `tests/Unit/Support/Tenancy/TenantSecretFileTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantSecretFile;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_materialize_writes_value_to_per_tenant_path_with_0600_perms(): void
    {
        $t = Tenant::create(['id' => '33333333-3333-3333-3333-333333333333', 'name' => 'Mat', 'slug' => 'mat']);
        $t->setSecret('fcm.service_account_json', '{"foo":"bar"}');
        tenancy()->initialize($t);

        $path = TenantSecretFile::materialize('fcm.service_account_json');

        $this->assertFileExists($path);
        $this->assertSame('{"foo":"bar"}', file_get_contents($path));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        $this->assertStringContainsString("tenant_runtime/{$t->id}/", $path);

        tenancy()->end();
    }

    public function test_materialize_refreshes_when_tenant_updated(): void
    {
        $t = Tenant::create(['id' => '44444444-4444-4444-4444-444444444444', 'name' => 'Refresh', 'slug' => 'refresh']);
        $t->setSecret('fcm.project_id', 'v1');
        tenancy()->initialize($t);

        $p1 = TenantSecretFile::materialize('fcm.project_id');
        $this->assertSame('v1', file_get_contents($p1));

        $t->setSecret('fcm.project_id', 'v2');
        $t->refresh();
        tenancy()->end();
        tenancy()->initialize($t->fresh());

        $p2 = TenantSecretFile::materialize('fcm.project_id');
        $this->assertSame('v2', file_get_contents($p2));

        tenancy()->end();
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=TenantSecretFileTest`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement the materializer**

```php
<?php

namespace App\Support\Tenancy;

use RuntimeException;

class TenantSecretFile
{
    public static function materialize(string $key): string
    {
        $tenant = tenant();
        if ($tenant === null) {
            throw new RuntimeException('TenantSecretFile::materialize requires an initialized tenant.');
        }

        $value = $tenant->getSecret($key);
        if ($value === null) {
            throw new RuntimeException("Tenant {$tenant->id} has no secret '{$key}'.");
        }

        $cached = storage_path("app/tenant_runtime/{$tenant->id}/" . md5($key) . '.bin');

        $tenantTs = $tenant->updated_at?->timestamp ?? 0;
        $needsWrite = ! file_exists($cached) || filemtime($cached) < $tenantTs;

        if ($needsWrite) {
            $dir = dirname($cached);
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($cached, $value);
            chmod($cached, 0600);
        }

        return $cached;
    }

    public static function clearStale(int $maxAgeMinutes = 1440): int
    {
        $root = storage_path('app/tenant_runtime');
        if (! is_dir($root)) {
            return 0;
        }

        $threshold = time() - ($maxAgeMinutes * 60);
        $deleted = 0;

        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($rii as $f) {
            if ($f->isFile() && $f->getMTime() < $threshold) {
                @unlink($f->getPathname());
                $deleted++;
            }
        }
        return $deleted;
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=TenantSecretFileTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/Tenancy/TenantSecretFile.php tests/Unit/Support/Tenancy/TenantSecretFileTest.php
git commit -m "feat(tenancy): TenantSecretFile materializer (lazy tmpfile, 0600 perms)"
```

### Task 3.2: Closure-based FCM config

**Files:**
- Modify: `config/notifications.php`

- [ ] **Step 1: Replace static values with closures**

Replace the entire contents of `config/notifications.php`:

```php
<?php

use App\Support\Tenancy\TenantSecretFile;

return [
    'fcm' => [
        // Closures defer resolution until tenancy is initialized.
        // Falls back to global env path/id for central-context jobs that
        // somehow still need FCM (rare; flag in PushNotifier).
        'service_account_path' => function () {
            return tenant() && tenant()->hasSecret('fcm.service_account_json')
                ? TenantSecretFile::materialize('fcm.service_account_json')
                : env('FCM_SERVICE_ACCOUNT_PATH', 'firebase/service-account.json');
        },
        'project_id' => function () {
            return tenant()?->getSecret('fcm.project_id') ?? env('FCM_PROJECT_ID', 'fewaoms');
        },
    ],
    'sms'   => ['enabled' => env('SMS_NOTIFICATIONS_ENABLED', false)],
    'email' => ['enabled' => env('EMAIL_NOTIFICATIONS_ENABLED', true)],
];
```

- [ ] **Step 2: Verify config loads**

Run: `php artisan config:show notifications.fcm`
Expected: Shows `Closure` for both keys (resolution is deferred to call site).

- [ ] **Step 3: Commit**

```bash
git add config/notifications.php
git commit -m "feat(tenancy): defer FCM config resolution via closures (tenant-aware)"
```

### Task 3.3: Refactor `PushNotifier` to use tenant secrets

**Files:**
- Modify: `app/Services/Notifications/PushNotifier.php`
- Test: `tests/Feature/Notifications/PushNotifierTenantAwareTest.php`

- [ ] **Step 1: Read the existing PushNotifier to understand current shape**

Run: `cat app/Services/Notifications/PushNotifier.php | head -60`
Expected: shows current `config('notifications.fcm.service_account_path')` and `config('notifications.fcm.project_id')` usage.

- [ ] **Step 2: Write a tenant-aware behavior test**

```php
<?php

namespace Tests\Feature\Notifications;

use App\Models\Tenant;
use App\Services\Notifications\PushNotifier;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PushNotifierTenantAwareTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_no_ops_when_tenant_has_no_fcm_secret(): void
    {
        $t = Tenant::create(['id' => '55555555-5555-5555-5555-555555555555', 'name' => 'NoFcm', 'slug' => 'nofcm']);
        tenancy()->initialize($t);

        Log::spy();
        $notifier = app(PushNotifier::class);
        $sent = $notifier->send(['fake-token'], title: 'x', body: 'y');

        $this->assertSame(0, $sent);
        Log::shouldHaveReceived('warning')->once();

        tenancy()->end();
    }
}
```

- [ ] **Step 3: Run test, verify failure (or wrong behavior)**

Run: `php artisan test --filter=PushNotifierTenantAwareTest`
Expected: FAIL — either the method doesn't exist or it tries to open a non-existent SA file and explodes.

- [ ] **Step 4: Modify `PushNotifier::send()` to gracefully no-op**

In `app/Services/Notifications/PushNotifier.php`, locate the entry point that builds the FCM client. Wrap with a guard:

```php
public function send(array $tokens, string $title, string $body, array $data = []): int
{
    $tenant = tenant();
    if ($tenant !== null && ! $tenant->hasSecret('fcm.service_account_json')) {
        \Log::warning('PushNotifier: tenant has no FCM service account; skipping push.', [
            'tenant_id' => $tenant->id,
            'token_count' => count($tokens),
        ]);
        return 0;
    }

    // ... existing send logic, now reading config('notifications.fcm.*') closures
    $saPath    = config('notifications.fcm.service_account_path');   // already a path string from closure
    $projectId = config('notifications.fcm.project_id');             // already a string from closure
    // ... unchanged from here
}
```

> If the existing method has a different signature, preserve it — only add the early-return guard at the top and ensure `config()` reads happen *inside* the method (post-closure resolution) rather than at construct time.

- [ ] **Step 5: Run test, verify pass**

Run: `php artisan test --filter=PushNotifierTenantAwareTest`
Expected: PASS.

- [ ] **Step 6: Run full suite to catch regressions**

Run: `php artisan test --testsuite=Feature --filter=Notifications`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Services/Notifications/PushNotifier.php tests/Feature/Notifications/PushNotifierTenantAwareTest.php
git commit -m "feat(tenancy): PushNotifier reads FCM creds from tenant secrets, no-ops gracefully"
```

---

## Phase 4: Path conventions + URL helpers

### Task 4.1: `TenantPaths` helper

**Files:**
- Create: `app/Support/Tenancy/TenantPaths.php`
- Test: `tests/Unit/Support/Tenancy/TenantPathsTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Tenancy;

use App\Support\Tenancy\TenantPaths;
use PHPUnit\Framework\TestCase;

class TenantPathsTest extends TestCase
{
    public function test_branding_paths(): void
    {
        $this->assertSame('branding/logo.png', TenantPaths::brandingLogo());
        $this->assertSame('branding/favicon.ico', TenantPaths::brandingFavicon());
        $this->assertSame('branding/pwa-192.png', TenantPaths::brandingPwa192());
        $this->assertSame('branding/pwa-512.png', TenantPaths::brandingPwa512());
    }

    public function test_member_photo(): void
    {
        $this->assertSame('members/123/photo.jpg', TenantPaths::memberPhoto(123));
    }

    public function test_news_cover(): void
    {
        $this->assertSame('news/9/cover.jpg', TenantPaths::newsCover(9));
    }

    public function test_certificate(): void
    {
        $this->assertSame('certificates/c-77.pdf', TenantPaths::certificate('c-77'));
    }

    public function test_document(): void
    {
        $this->assertSame('documents/Member/42/scan.pdf', TenantPaths::document('Member', 42, 'scan.pdf'));
    }

    public function test_import_and_export(): void
    {
        $this->assertSame('imports/batch-7.csv', TenantPaths::import('batch-7.csv'));
        $this->assertSame('exports/2026-05/dump.zip', TenantPaths::export('2026-05/dump.zip'));
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=TenantPathsTest`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement helpers**

```php
<?php

namespace App\Support\Tenancy;

class TenantPaths
{
    public static function brandingLogo(): string    { return 'branding/logo.png'; }
    public static function brandingFavicon(): string { return 'branding/favicon.ico'; }
    public static function brandingPwa192(): string  { return 'branding/pwa-192.png'; }
    public static function brandingPwa512(): string  { return 'branding/pwa-512.png'; }

    public static function memberPhoto(int|string $memberId): string
    {
        return "members/{$memberId}/photo.jpg";
    }

    public static function newsCover(int|string $newsId): string
    {
        return "news/{$newsId}/cover.jpg";
    }

    public static function certificate(int|string $certId): string
    {
        return "certificates/{$certId}.pdf";
    }

    public static function document(string $modelClass, int|string $modelId, string $filename): string
    {
        $base = class_basename($modelClass);
        return "documents/{$base}/{$modelId}/{$filename}";
    }

    public static function import(string $filename): string
    {
        return "imports/{$filename}";
    }

    public static function export(string $filename): string
    {
        return "exports/{$filename}";
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=TenantPathsTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/Tenancy/TenantPaths.php tests/Unit/Support/Tenancy/TenantPathsTest.php
git commit -m "feat(tenancy): TenantPaths convention helpers (branding, members, certificates, ...)"
```

### Task 4.2: `tenant_public_url()` helper for pre-auth contexts

**Files:**
- Create: `app/Support/Tenancy/helpers.php`
- Modify: `composer.json` (autoload files)
- Test: `tests/Unit/Support/Tenancy/PublicUrlHelperTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicUrlHelperTest extends TestCase
{
    use RefreshDatabase;

    public function test_helper_builds_central_host_url_without_initializing_tenancy(): void
    {
        $t = Tenant::create(['id' => '66666666-6666-6666-6666-666666666666', 'name' => 'Pub', 'slug' => 'pub']);
        $url = tenant_public_url($t, 'branding/logo.png');
        $this->assertStringEndsWith("/storage/tenant{$t->id}/branding/logo.png", $url);
        // should NOT have initialized tenancy as a side effect
        $this->assertNull(tenant());
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=PublicUrlHelperTest`
Expected: FAIL — function not defined.

- [ ] **Step 3: Create the helpers file**

```php
<?php

use App\Models\Tenant;

if (! function_exists('tenant_public_url')) {
    function tenant_public_url(Tenant $tenant, string $path): string
    {
        $path = ltrim($path, '/');
        return url("/storage/tenant{$tenant->id}/{$path}");
    }
}
```

- [ ] **Step 4: Register the file in composer autoload**

Edit `composer.json`. Inside `"autoload"` → `"files"` (create the array if missing), add:
```json
"autoload": {
    "psr-4": { ... },
    "files": [
        "app/Support/Tenancy/helpers.php"
    ]
}
```

- [ ] **Step 5: Regenerate autoload**

Run: `composer dump-autoload -o`
Expected: `Generated optimized autoload files`.

- [ ] **Step 6: Run test, verify pass**

Run: `php artisan test --filter=PublicUrlHelperTest`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Support/Tenancy/helpers.php composer.json composer.lock tests/Unit/Support/Tenancy/PublicUrlHelperTest.php
git commit -m "feat(tenancy): tenant_public_url() helper for central/pre-auth contexts"
```

---

## Phase 5: Signed URL controller for private files

> **Existing context:** [`routes/tenant-web.php`](../../routes/tenant-web.php) already registers `Route::get('/files/private/{path}', [PrivateFileDownloadController::class, 'show'])->middleware('signed')->name('files.private')`. That uses Laravel's built-in `URL::signedRoute()` and runs **inside tenant subdomain context** — fine for in-app links where the user is already on `org1.fewaoms.com`.
>
> The new controller in this phase serves a different need: **central-host, cross-context** signed URLs (e.g., email attachments, mobile API responses where the tenant subdomain isn't yet resolved, system-generated links). The token embeds `tenant_id` so the controller initializes tenancy itself. **Both controllers coexist.**

### Task 5.1: Token signer/verifier utility

**Files:**
- Create: `app/Support/Tenancy/SignedFileToken.php`
- Test: `tests/Unit/Support/Tenancy/SignedFileTokenTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SignedFileTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_round_trip_succeeds(): void
    {
        $t = Tenant::create(['id' => '77777777-7777-7777-7777-777777777777', 'name' => 'Sign', 'slug' => 'sign']);
        $token = SignedFileToken::issue($t->id, 'private', 'certificates/1.pdf', actorId: 5, ttl: 60);
        $payload = SignedFileToken::verify($token);
        $this->assertSame($t->id, $payload['tenant_id']);
        $this->assertSame('private', $payload['disk']);
        $this->assertSame('certificates/1.pdf', $payload['path']);
        $this->assertSame(5, $payload['actor_id']);
    }

    public function test_expired_token_throws(): void
    {
        $token = SignedFileToken::issue('aaaa', 'private', 'p.pdf', ttl: -1);
        $this->expectExceptionMessage('expired');
        SignedFileToken::verify($token);
    }

    public function test_tampered_token_throws(): void
    {
        $token = SignedFileToken::issue('bbbb', 'private', 'p.pdf', ttl: 60);
        $this->expectExceptionMessage('signature');
        SignedFileToken::verify($token . 'x');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=SignedFileTokenTest`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement the signer**

```php
<?php

namespace App\Support\Tenancy;

use RuntimeException;

class SignedFileToken
{
    public static function issue(string $tenantId, string $disk, string $path, ?int $actorId = null, int $ttl = 300): string
    {
        $payload = json_encode([
            'tenant_id' => $tenantId,
            'disk' => $disk,
            'path' => $path,
            'actor_id' => $actorId,
            'exp' => time() + $ttl,
        ], JSON_THROW_ON_ERROR);

        $b64 = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $b64, config('app.key'));
        return $b64 . '.' . $sig;
    }

    public static function verify(string $token): array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            throw new RuntimeException('Invalid signed-file token format.');
        }
        [$b64, $sig] = $parts;

        $expected = hash_hmac('sha256', $b64, config('app.key'));
        if (! hash_equals($expected, $sig)) {
            throw new RuntimeException('Invalid signed-file token signature.');
        }

        $padded = $b64 . str_repeat('=', (4 - strlen($b64) % 4) % 4);
        $json = base64_decode(strtr($padded, '-_', '+/'), true);
        if ($json === false) {
            throw new RuntimeException('Invalid signed-file token payload.');
        }

        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('Signed-file token expired.');
        }
        return $payload;
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=SignedFileTokenTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/Tenancy/SignedFileToken.php tests/Unit/Support/Tenancy/SignedFileTokenTest.php
git commit -m "feat(tenancy): SignedFileToken HMAC signer/verifier for private files"
```

### Task 5.2: `SignedFileController` + route

**Files:**
- Create: `app/Http/Controllers/SignedFileController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Files/SignedFileControllerTest.php`

- [ ] **Step 1: Write the feature test**

```php
<?php

namespace Tests\Feature\Files;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SignedFileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_token_serves_private_file_inside_tenant_context(): void
    {
        $t = Tenant::create(['id' => '88888888-8888-8888-8888-888888888888', 'name' => 'Sf', 'slug' => 'sf']);
        tenancy()->initialize($t);
        Storage::disk('private')->put('certificates/c1.pdf', 'PDF-BYTES');
        tenancy()->end();

        $token = SignedFileToken::issue($t->id, 'private', 'certificates/c1.pdf', ttl: 60);
        $resp = $this->get("/files/signed/{$token}");

        $resp->assertOk();
        $this->assertSame('PDF-BYTES', $resp->streamedContent() ?? $resp->getContent());
    }

    public function test_invalid_token_returns_403(): void
    {
        $this->get('/files/signed/garbage')->assertForbidden();
    }

    public function test_expired_token_returns_403(): void
    {
        $tok = SignedFileToken::issue('aaaa', 'private', 'p.pdf', ttl: -1);
        $this->get("/files/signed/{$tok}")->assertForbidden();
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=SignedFileControllerTest`
Expected: FAIL — 404 (route missing).

- [ ] **Step 3: Implement the controller**

```php
<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Stancl\Tenancy\Facades\Tenancy;
use Symfony\Component\HttpFoundation\Response;

class SignedFileController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        try {
            $payload = SignedFileToken::verify($token);
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $tenant = Tenant::find($payload['tenant_id']);
        abort_if($tenant === null, 404);

        try {
            tenancy()->initialize($tenant);

            $disk = $payload['disk'] ?? 'private';
            $path = $payload['path'];

            abort_unless(Storage::disk($disk)->exists($path), 404);

            return Storage::disk($disk)->response($path);
        } finally {
            tenancy()->end();
        }
    }
}
```

- [ ] **Step 4: Register the route in `routes/web.php`**

Add (in the central section — outside any tenancy middleware):

```php
use App\Http\Controllers\SignedFileController;

Route::get('/files/signed/{token}', [SignedFileController::class, 'show'])
    ->where('token', '[A-Za-z0-9_\-\.]+')
    ->name('files.signed');
```

- [ ] **Step 5: Run test, verify pass**

Run: `php artisan test --filter=SignedFileControllerTest`
Expected: PASS (3 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/SignedFileController.php routes/web.php tests/Feature/Files/SignedFileControllerTest.php
git commit -m "feat(tenancy): /files/signed/{token} controller serves private files via HMAC"
```

---

## Phase 6: Storage quota observer

### Task 6.1: `StorageQuotaExceeded` exception

**Files:**
- Create: `app/Exceptions/StorageQuotaExceeded.php`

- [ ] **Step 1: Implement the exception**

```php
<?php

namespace App\Exceptions;

use RuntimeException;

class StorageQuotaExceeded extends RuntimeException
{
    public function __construct(
        public readonly string $tenantId,
        public readonly int $usedBytes,
        public readonly int $limitBytes,
    ) {
        parent::__construct(sprintf(
            'Tenant %s exceeded storage quota (%d / %d bytes).',
            $tenantId, $usedBytes, $limitBytes,
        ));
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/Exceptions/StorageQuotaExceeded.php
git commit -m "feat(tenancy): StorageQuotaExceeded exception"
```

### Task 6.2: `TenantStorageObserver`

**Files:**
- Create: `app/Observers/TenantStorageObserver.php`
- Create: `app/Providers/TenantStorageServiceProvider.php`
- Modify: `bootstrap/providers.php`
- Test: `tests/Feature/Tenancy/StorageQuotaTest.php`

- [ ] **Step 1: Write the feature test**

```php
<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\StorageQuotaExceeded;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class StorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_put_increments_storage_used_bytes(): void
    {
        $t = Tenant::create(['id' => '99999999-9999-9999-9999-999999999999', 'name' => 'Q', 'slug' => 'q']);
        tenancy()->initialize($t);
        Storage::disk('public')->putTracked('branding/logo.png', str_repeat('x', 1024));
        tenancy()->end();

        $this->assertGreaterThanOrEqual(1024, $t->fresh()->storage_used_bytes);
    }

    public function test_delete_decrements_storage_used_bytes(): void
    {
        $t = Tenant::create(['id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa', 'name' => 'D', 'slug' => 'd']);
        tenancy()->initialize($t);
        Storage::disk('public')->putTracked('a.txt', str_repeat('y', 500));
        Storage::disk('public')->deleteTracked('a.txt');
        tenancy()->end();

        $this->assertSame(0, (int) $t->fresh()->storage_used_bytes);
    }

    public function test_quota_block_when_plan_limit_exceeded(): void
    {
        $t = Tenant::create([
            'id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'name' => 'L', 'slug' => 'l',
            'storage_used_bytes' => 0,
            'data' => ['quota_override_bytes' => 100],
        ]);
        tenancy()->initialize($t);

        $this->expectException(StorageQuotaExceeded::class);
        Storage::disk('public')->putTracked('big.txt', str_repeat('z', 200));

        tenancy()->end();
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=StorageQuotaTest`
Expected: FAIL — observer not wired; `storage_used_bytes` stays 0.

- [ ] **Step 3: Implement the observer**

```php
<?php

namespace App\Observers;

use App\Exceptions\StorageQuotaExceeded;
use App\Models\Tenant;

class TenantStorageObserver
{
    public function recordPut(string $disk, string $path, int $bytes, ?int $previousBytes = null): void
    {
        $tenant = tenant();
        if ($tenant === null) {
            return;
        }

        $delta = $bytes - ($previousBytes ?? 0);
        if ($delta === 0) {
            return;
        }

        Tenant::where('id', $tenant->id)->increment('storage_used_bytes', $delta);
        $tenant->refresh();

        $limit = $this->limitBytes($tenant);
        if ($limit !== null && $tenant->storage_used_bytes > $limit) {
            // Roll back the bytes we just counted to keep the gauge honest.
            Tenant::where('id', $tenant->id)->decrement('storage_used_bytes', $delta);
            throw new StorageQuotaExceeded($tenant->id, $tenant->storage_used_bytes + $delta, $limit);
        }
    }

    public function recordDelete(int $bytes): void
    {
        $tenant = tenant();
        if ($tenant === null || $bytes <= 0) {
            return;
        }
        Tenant::where('id', $tenant->id)->decrement('storage_used_bytes', $bytes);
    }

    private function limitBytes(Tenant $tenant): ?int
    {
        $override = $tenant->data['quota_override_bytes'] ?? null;
        if ($override !== null) {
            return (int) $override;
        }

        $row = \DB::connection('central')
            ->table('tenant_subscriptions as s')
            ->join('plans as p', 'p.id', '=', 's.plan_id')
            ->where('s.tenant_id', $tenant->id)
            ->whereIn('s.status', ['active', 'trial'])
            ->orderByDesc('s.id')
            ->value('p.storage_limit_bytes');

        return $row !== null ? (int) $row : null;
    }
}
```

- [ ] **Step 4: Create `TenantStorageServiceProvider` with `putTracked` / `deleteTracked` macros**

> **Why macros, not native Storage events?** Laravel's `Storage` facade does not emit native put/delete events. Two viable approaches: (a) macros that wrap `put`/`delete` and require explicit opt-in at call sites, or (b) a custom filesystem driver that decorates each disk transparently. We pick (a) — explicit opt-in is clearer when reading code, easier to test, and avoids accidentally counting framework-internal writes. Untracked `put()` / `delete()` keep working for non-tenant code paths.

Create `app/Providers/TenantStorageServiceProvider.php`:

```php
<?php

namespace App\Providers;

use App\Observers\TenantStorageObserver;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\ServiceProvider;

class TenantStorageServiceProvider extends ServiceProvider
{
    public function boot(TenantStorageObserver $observer): void
    {
        FilesystemAdapter::macro('putTracked', function (string $path, mixed $contents, mixed $options = []) use ($observer) {
            /** @var \Illuminate\Filesystem\FilesystemAdapter $this */
            $bytes = match (true) {
                is_string($contents)       => strlen($contents),
                is_resource($contents)     => (int) (fstat($contents)['size'] ?? 0),
                $contents instanceof \Illuminate\Http\UploadedFile => $contents->getSize() ?? 0,
                default                    => 0,
            };
            $previousBytes = $this->exists($path) ? $this->size($path) : null;

            // Throws StorageQuotaExceeded BEFORE writing if the new bytes would exceed the limit.
            $observer->recordPut('?', $path, $bytes, $previousBytes);

            return $this->put($path, $contents, $options);
        });

        FilesystemAdapter::macro('deleteTracked', function (string|array $paths) use ($observer) {
            /** @var \Illuminate\Filesystem\FilesystemAdapter $this */
            $paths = (array) $paths;
            $totalBytes = 0;
            foreach ($paths as $p) {
                if ($this->exists($p)) {
                    $totalBytes += $this->size($p);
                }
            }
            $result = $this->delete($paths);
            $observer->recordDelete($totalBytes);
            return $result;
        });
    }
}
```

- [ ] **Step 5: Update test in Step 1 to use the new macros**

Replace `Storage::disk('public')->put(...)` → `Storage::disk('public')->putTracked(...)` and `delete(...)` → `deleteTracked(...)` in `tests/Feature/Tenancy/StorageQuotaTest.php`. (If you wrote the test earlier with `put`/`delete` they will silently no-op the observer.)

- [ ] **Step 6: Register the provider**

In `bootstrap/providers.php` add:

```php
return [
    // ... existing providers
    App\Providers\TenantStorageServiceProvider::class,
];
```

- [ ] **Step 7: Run test, verify pass**

Run: `php artisan test --filter=StorageQuotaTest`
Expected: PASS (3 tests).

- [ ] **Step 8: Commit**

```bash
git add app/Exceptions/StorageQuotaExceeded.php app/Observers/TenantStorageObserver.php app/Providers/TenantStorageServiceProvider.php bootstrap/providers.php tests/Feature/Tenancy/StorageQuotaTest.php
git commit -m "feat(tenancy): putTracked/deleteTracked macros + quota enforcement via observer"
```

---

## Phase 7: Provisioning gate

### Task 7.1: `TenantSetupStatus` service

**Files:**
- Create: `app/Services/Tenancy/TenantSetupStatus.php`
- Test: `tests/Unit/Services/Tenancy/TenantSetupStatusTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Services\Tenancy;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSetupStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_reports_all_false_for_fresh_tenant(): void
    {
        $t = Tenant::create(['id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc', 'name' => 'Fresh', 'slug' => 'fresh']);
        $this->assertSame([
            'admin_user' => false, 'fcm_secret' => false, 'branding_logo' => false, 'brand_colors' => false,
        ], app(TenantSetupStatus::class)->checklist($t));
        $this->assertFalse(app(TenantSetupStatus::class)->isComplete($t));
    }

    public function test_checklist_all_true_when_everything_configured(): void
    {
        $t = Tenant::create([
            'id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'name' => 'Full', 'slug' => 'full',
            'admin_email' => 'admin@example.test',
            'data' => ['branding' => ['primary_color' => '#FF0000']],
        ]);
        $t->setSecret('fcm.service_account_json', '{"x":1}');
        tenancy()->initialize($t);
        Storage::disk('public')->put(TenantPaths::brandingLogo(), 'PNG');
        tenancy()->end();

        $svc = app(TenantSetupStatus::class);
        $this->assertSame([
            'admin_user' => true, 'fcm_secret' => true, 'branding_logo' => true, 'brand_colors' => true,
        ], $svc->checklist($t->fresh()));
        $this->assertTrue($svc->isComplete($t->fresh()));
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=TenantSetupStatusTest`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement the service**

```php
<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;

class TenantSetupStatus
{
    /**
     * @return array{admin_user: bool, fcm_secret: bool, branding_logo: bool, brand_colors: bool}
     */
    public function checklist(Tenant $tenant): array
    {
        $brandingLogoExists = false;
        try {
            tenancy()->initialize($tenant);
            $brandingLogoExists = Storage::disk('public')->exists(TenantPaths::brandingLogo());
        } finally {
            tenancy()->end();
        }

        return [
            'admin_user'    => filled($tenant->admin_email),
            'fcm_secret'    => $tenant->hasSecret('fcm.service_account_json'),
            'branding_logo' => $brandingLogoExists,
            'brand_colors'  => filled(($tenant->data['branding']['primary_color'] ?? null)),
        ];
    }

    public function isComplete(Tenant $tenant): bool
    {
        return ! in_array(false, $this->checklist($tenant), true);
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=TenantSetupStatusTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Tenancy/TenantSetupStatus.php tests/Unit/Services/Tenancy/TenantSetupStatusTest.php
git commit -m "feat(tenancy): TenantSetupStatus checklist service"
```

### Task 7.2: Auto-transition `provisioning` → `active` on completion

**Files:**
- Create: `app/Observers/TenantProvisioningObserver.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/Tenancy/AutoActivateOnCompleteTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AutoActivateOnCompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_flips_to_active_when_checklist_completes(): void
    {
        $t = Tenant::create([
            'id' => 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee',
            'name' => 'Auto', 'slug' => 'auto',
            'status' => 'provisioning',
            'admin_email' => 'a@b.test',
            'data' => ['branding' => ['primary_color' => '#000']],
        ]);
        $t->setSecret('fcm.service_account_json', '{}');
        tenancy()->initialize($t);
        Storage::disk('public')->put(TenantPaths::brandingLogo(), 'PNG');
        tenancy()->end();

        // Trigger the observer by saving the tenant once more
        $t->fresh()->touch();

        $this->assertSame('active', $t->fresh()->status);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=AutoActivateOnCompleteTest`
Expected: FAIL — status stays `provisioning`.

- [ ] **Step 3: Implement the observer**

```php
<?php

namespace App\Observers;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;

class TenantProvisioningObserver
{
    public function __construct(private readonly TenantSetupStatus $status) {}

    public function saved(Tenant $tenant): void
    {
        if ($tenant->status !== 'provisioning') {
            return;
        }
        if ($this->status->isComplete($tenant)) {
            // Use updateQuietly to avoid recursion through saved()
            $tenant->forceFill(['status' => 'active'])->saveQuietly();
        }
    }
}
```

- [ ] **Step 4: Register the observer in `app/Providers/AppServiceProvider.php` `boot()`**

```php
\App\Models\Tenant::observe(\App\Observers\TenantProvisioningObserver::class);
```

- [ ] **Step 5: Run test, verify pass**

Run: `php artisan test --filter=AutoActivateOnCompleteTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Observers/TenantProvisioningObserver.php app/Providers/AppServiceProvider.php tests/Feature/Tenancy/AutoActivateOnCompleteTest.php
git commit -m "feat(tenancy): auto-activate tenant when setup checklist completes"
```

---

## Phase 8: Tenant deletion cleanup

### Task 8.1: `PurgeTenantFiles` job

**Files:**
- Create: `app/Jobs/Tenants/PurgeTenantFiles.php`
- Test: `tests/Feature/Tenancy/PurgeTenantFilesJobTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PurgeTenantFilesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_deletes_per_tenant_dirs_and_nulls_secrets(): void
    {
        $t = Tenant::create(['id' => 'ffffffff-ffff-ffff-ffff-ffffffffffff', 'name' => 'P', 'slug' => 'p']);
        $t->setSecret('fcm.project_id', 'x');
        tenancy()->initialize($t);
        Storage::disk('public')->put('branding/logo.png', 'PNG');
        Storage::disk('private')->put('certificates/c.pdf', 'PDF');
        tenancy()->end();

        (new PurgeTenantFiles($t->id))->handle();

        $tid = $t->id;
        $this->assertFalse(Storage::disk('public')->exists("tenant{$tid}/branding/logo.png"));
        $this->assertFalse(Storage::disk('private')->exists("tenant{$tid}/certificates/c.pdf"));
        $this->assertNull($t->fresh()->data['secrets'] ?? null);
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=PurgeTenantFilesJobTest`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement the job**

```php
<?php

namespace App\Jobs\Tenants;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PurgeTenantFiles implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $tenantId) {}

    public function handle(): void
    {
        $tenant = Tenant::withTrashed()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $tid = $tenant->id;

        // Public/private disks already use tenancy-prefixed paths when
        // tenancy is initialized; we delete *outside* tenancy here so we
        // can address the tenant prefix directly via the central disk root.
        Storage::disk('public')->deleteDirectory("tenant{$tid}");
        Storage::disk('private')->deleteDirectory("tenant{$tid}");

        File::deleteDirectory(storage_path("app/tenant_runtime/{$tid}"));

        $data = $tenant->data ?? [];
        unset($data['secrets']);
        $tenant->forceFill(['data' => $data])->saveQuietly();

        TenantSecretAudit::log(
            tenant: $tenant,
            key: '*',
            action: 'purge',
            actorType: 'system',
        );
    }
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=PurgeTenantFilesJobTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Jobs/Tenants/PurgeTenantFiles.php tests/Feature/Tenancy/PurgeTenantFilesJobTest.php
git commit -m "feat(tenancy): PurgeTenantFiles job — wipes tenant disk dirs + secrets"
```

### Task 8.2: Hook job to existing deletion flow

**Files:**
- Modify: `app/Models/Tenant.php` (add `deleting` event hook in a boot method) **or** add observer
- Test: `tests/Feature/Tenancy/PurgeOnDeletionTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PurgeOnDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_force_delete_dispatches_purge_job(): void
    {
        Bus::fake();
        $t = Tenant::create(['id' => '12121212-1212-1212-1212-121212121212', 'name' => 'D', 'slug' => 'd']);
        $t->forceDelete();
        Bus::assertDispatched(PurgeTenantFiles::class, fn ($j) => $j->tenantId === '12121212-1212-1212-1212-121212121212');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=PurgeOnDeletionTest`
Expected: FAIL — job not dispatched.

- [ ] **Step 3: Add a `forceDeleting` hook on `Tenant` model**

In `app/Models/Tenant.php`, add a `booted()` static method (or extend existing one):

```php
protected static function booted(): void
{
    static::forceDeleting(function (self $tenant) {
        \App\Jobs\Tenants\PurgeTenantFiles::dispatch($tenant->id);
    });
}
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=PurgeOnDeletionTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models/Tenant.php tests/Feature/Tenancy/PurgeOnDeletionTest.php
git commit -m "feat(tenancy): dispatch PurgeTenantFiles on Tenant force-delete"
```

---

## Phase 9: Superadmin UI

### Task 9.1: Secrets management Livewire tab

**Files:**
- Create: `app/Livewire/Superadmin/Tenants/SecretsTab.php`
- Create: `resources/views/livewire/superadmin/tenants/secrets-tab.blade.php`
- Test: `tests/Feature/Livewire/Superadmin/SecretsTabTest.php`

- [ ] **Step 1: Write the Livewire feature test**

```php
<?php

namespace Tests\Feature\Livewire\Superadmin;

use App\Livewire\Superadmin\Tenants\SecretsTab;
use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SecretsTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploading_fcm_json_stores_encrypted_and_audits(): void
    {
        $t = Tenant::create(['id' => '13131313-1313-1313-1313-131313131313', 'name' => 'UI', 'slug' => 'ui']);
        $json = '{"type":"service_account","project_id":"p"}';

        Livewire::test(SecretsTab::class, ['tenant' => $t])
            ->set('fcmJson', $json)
            ->set('fcmProjectId', 'p')
            ->call('saveFcm')
            ->assertHasNoErrors()
            ->assertSee('FCM credentials saved');

        $this->assertSame($json, $t->fresh()->getSecret('fcm.service_account_json'));
        $this->assertSame('p', $t->fresh()->getSecret('fcm.project_id'));
        $this->assertSame(2, TenantSecretAudit::query()->where('tenant_id', $t->id)->count());
    }

    public function test_view_does_not_show_decrypted_value(): void
    {
        $t = Tenant::create(['id' => '14141414-1414-1414-1414-141414141414', 'name' => 'Hidden', 'slug' => 'hidden']);
        $t->setSecret('fcm.service_account_json', '{"hidden":"VERY_SECRET"}');

        Livewire::test(SecretsTab::class, ['tenant' => $t->fresh()])
            ->assertDontSee('VERY_SECRET')
            ->assertSee('Configured');
    }
}
```

- [ ] **Step 2: Run test, verify failure**

Run: `php artisan test --filter=SecretsTabTest`
Expected: FAIL — component not found.

- [ ] **Step 3: Implement the component**

```php
<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Tenant;
use Livewire\Attributes\Validate;
use Livewire\Component;

class SecretsTab extends Component
{
    public Tenant $tenant;

    #[Validate('required|json')]
    public string $fcmJson = '';

    #[Validate('required|string|max:128')]
    public string $fcmProjectId = '';

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->fcmProjectId = $tenant->getSecret('fcm.project_id') ?? '';
    }

    public function saveFcm(): void
    {
        $this->validate();
        $this->tenant->setSecret('fcm.service_account_json', $this->fcmJson);
        $this->tenant->setSecret('fcm.project_id', $this->fcmProjectId);
        $this->fcmJson = '';
        $this->dispatch('notify', message: 'FCM credentials saved.');
        $this->tenant->refresh();
    }

    public function clearFcm(): void
    {
        $this->tenant->forgetSecret('fcm.service_account_json');
        $this->tenant->forgetSecret('fcm.project_id');
        $this->dispatch('notify', message: 'FCM credentials cleared.');
        $this->tenant->refresh();
    }

    public function render()
    {
        return view('livewire.superadmin.tenants.secrets-tab', [
            'fcmConfigured' => $this->tenant->hasSecret('fcm.service_account_json'),
        ]);
    }
}
```

- [ ] **Step 4: Implement the view**

```blade
<div class="space-y-6">
    <div class="rounded border p-4">
        <h3 class="font-semibold">Firebase Cloud Messaging</h3>
        <p class="text-sm text-gray-600">Service account JSON is encrypted at rest. The decrypted value is never shown.</p>

        @if ($fcmConfigured)
            <div class="mt-2 flex items-center justify-between">
                <span class="inline-flex items-center gap-2 text-emerald-700">
                    <span class="size-2 rounded-full bg-emerald-500"></span> Configured
                </span>
                <button type="button" wire:click="clearFcm" class="text-red-600 text-sm">Clear</button>
            </div>
        @else
            <div class="mt-2 text-amber-700 text-sm">Not configured — push notifications disabled for this tenant.</div>
        @endif

        <form wire:submit="saveFcm" class="mt-4 space-y-3">
            <div>
                <label class="block text-sm font-medium">Project ID</label>
                <input type="text" wire:model="fcmProjectId" class="mt-1 w-full rounded border px-3 py-2" />
                @error('fcmProjectId') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium">Service account JSON</label>
                <textarea wire:model="fcmJson" rows="6" class="mt-1 w-full rounded border px-3 py-2 font-mono text-xs" placeholder='{"type":"service_account",...}'></textarea>
                @error('fcmJson') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
            </div>
            <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm">Save</button>
        </form>
    </div>
</div>
```

- [ ] **Step 5: Run test, verify pass**

Run: `php artisan test --filter=SecretsTabTest`
Expected: PASS.

- [ ] **Step 6: Wire the component into the existing tenant-detail page**

Locate the superadmin tenant-detail Blade (under `resources/views/livewire/superadmin/tenants/`) and add a tab/section that includes:
```blade
<livewire:superadmin.tenants.secrets-tab :tenant="$tenant" />
```

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/Superadmin/Tenants/SecretsTab.php resources/views/livewire/superadmin/tenants/secrets-tab.blade.php tests/Feature/Livewire/Superadmin/SecretsTabTest.php resources/views/livewire/superadmin/tenants/
git commit -m "feat(superadmin): SecretsTab Livewire — upload/clear FCM credentials"
```

### Task 9.2: Setup checklist Livewire component

**Files:**
- Create: `app/Livewire/Superadmin/Tenants/SetupChecklist.php`
- Create: `resources/views/livewire/superadmin/tenants/setup-checklist.blade.php`
- Test: `tests/Feature/Livewire/Superadmin/SetupChecklistTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Livewire\Superadmin;

use App\Livewire\Superadmin\Tenants\SetupChecklist;
use App\Models\Tenant;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SetupChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_checklist_with_red_and_green_states(): void
    {
        $t = Tenant::create(['id' => '15151515-1515-1515-1515-151515151515', 'name' => 'C', 'slug' => 'c']);
        Livewire::test(SetupChecklist::class, ['tenant' => $t])
            ->assertSee('admin_user')
            ->assertSee('fcm_secret')
            ->assertSee('branding_logo')
            ->assertSee('brand_colors');
    }
}
```

- [ ] **Step 2: Implement the component**

```php
<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;
use Livewire\Component;

class SetupChecklist extends Component
{
    public Tenant $tenant;

    public function render(TenantSetupStatus $status)
    {
        return view('livewire.superadmin.tenants.setup-checklist', [
            'items' => $status->checklist($this->tenant),
            'complete' => $status->isComplete($this->tenant),
        ]);
    }
}
```

- [ ] **Step 3: Implement the view**

```blade
<div class="rounded border p-4">
    <h3 class="font-semibold">Setup checklist</h3>
    <p class="text-sm text-gray-600">Tenant goes live only when all items are green.</p>
    <ul class="mt-3 space-y-1">
        @foreach ($items as $key => $ok)
            <li class="flex items-center gap-2 text-sm">
                <span @class([
                    'size-2 rounded-full',
                    'bg-emerald-500' => $ok,
                    'bg-red-500' => ! $ok,
                ])></span>
                <code class="text-xs">{{ $key }}</code>
                <span class="ml-auto text-xs text-gray-500">{{ $ok ? 'ok' : 'missing' }}</span>
            </li>
        @endforeach
    </ul>
    @if (! $complete)
        <div class="mt-3 text-amber-700 text-sm">Status: <strong>provisioning</strong> until all items complete.</div>
    @else
        <div class="mt-3 text-emerald-700 text-sm">Status: <strong>active</strong> — ready to use.</div>
    @endif
</div>
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=SetupChecklistTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Superadmin/Tenants/SetupChecklist.php resources/views/livewire/superadmin/tenants/setup-checklist.blade.php tests/Feature/Livewire/Superadmin/SetupChecklistTest.php
git commit -m "feat(superadmin): SetupChecklist Livewire — visual provisioning gate"
```

### Task 9.3: Branding logo upload UI (tenant admin)

**Files:**
- Create: `app/Livewire/Admin/Settings/BrandingTab.php`
- Create: `resources/views/livewire/admin/settings/branding-tab.blade.php`
- Test: `tests/Feature/Livewire/Admin/BrandingTabTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\Settings\BrandingTab;
use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BrandingTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_upload_writes_via_putTracked(): void
    {
        $t = Tenant::create(['id' => '16161616-1616-1616-1616-161616161616', 'name' => 'B', 'slug' => 'b']);
        tenancy()->initialize($t);

        Livewire::test(BrandingTab::class)
            ->set('logo', UploadedFile::fake()->image('logo.png', 32, 32))
            ->call('saveLogo')
            ->assertHasNoErrors();

        $this->assertTrue(Storage::disk('public')->exists(TenantPaths::brandingLogo()));

        tenancy()->end();
    }
}
```

- [ ] **Step 2: Implement the component**

```php
<?php

namespace App\Livewire\Admin\Settings;

use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class BrandingTab extends Component
{
    use WithFileUploads;

    #[Validate('required|image|max:1024')] // 1 MB
    public $logo;

    public function saveLogo(): void
    {
        $this->validate();
        $bytes = file_get_contents($this->logo->getRealPath());
        Storage::disk('public')->putTracked(TenantPaths::brandingLogo(), $bytes);
        $this->logo = null;
        $this->dispatch('notify', message: 'Logo updated.');
    }

    public function render()
    {
        return view('livewire.admin.settings.branding-tab');
    }
}
```

- [ ] **Step 3: Implement the view**

```blade
<div class="rounded border p-4">
    <h3 class="font-semibold">Logo</h3>
    <form wire:submit="saveLogo" class="mt-2 space-y-3">
        <input type="file" wire:model="logo" accept="image/png,image/jpeg" />
        @error('logo') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
        <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm" wire:loading.attr="disabled">Upload</button>
    </form>
</div>
```

- [ ] **Step 4: Run test, verify pass**

Run: `php artisan test --filter=BrandingTabTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Admin/Settings/BrandingTab.php resources/views/livewire/admin/settings/branding-tab.blade.php tests/Feature/Livewire/Admin/BrandingTabTest.php
git commit -m "feat(admin): BrandingTab Livewire — logo upload via putTracked"
```

---

## Phase 10: Cleanup + ops

### Task 10.1: Remove orphaned `fewaoms_tenant_uploads` volume

**Files:**
- Modify: `docker-compose.yml`

- [ ] **Step 1: Edit `docker-compose.yml`**

Remove these three lines (or equivalents) from the `app` and `web` service `volumes:` sections:
```yaml
- fewaoms_tenant_uploads:/var/www/html/storage/app/tenant_uploads
```

And from the top-level `volumes:` block:
```yaml
fewaoms_tenant_uploads:    { name: fewaoms_tenant_uploads }
```

- [ ] **Step 2: Verify compose still parses**

Run: `docker compose config | grep -c fewaoms_tenant_uploads`
Expected: `0`.

- [ ] **Step 3: Commit**

```bash
git add docker-compose.yml
git commit -m "chore(docker): remove orphaned fewaoms_tenant_uploads volume"
```

### Task 10.2: Document tenant_runtime cleanup cron

**Files:**
- Modify: `docs/ops/deploy-and-scheduling.md` (append a section)
- Create: `app/Console/Commands/TenantsClearRuntimeFiles.php`

- [ ] **Step 1: Write a clear-runtime artisan command**

```php
<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenantSecretFile;
use Illuminate\Console\Command;

class TenantsClearRuntimeFiles extends Command
{
    protected $signature = 'tenants:clear-runtime {--minutes=1440 : Files older than N minutes are deleted}';
    protected $description = 'Delete stale materialized tenant secret files from storage/app/tenant_runtime/';

    public function handle(): int
    {
        $deleted = TenantSecretFile::clearStale((int) $this->option('minutes'));
        $this->info("Deleted {$deleted} stale runtime files.");
        return self::SUCCESS;
    }
}
```

- [ ] **Step 2: Schedule it daily in `routes/console.php` (or `app/Console/Kernel.php`)**

```php
\Illuminate\Support\Facades\Schedule::command('tenants:clear-runtime')->dailyAt('04:00');
```

- [ ] **Step 3: Append the ops doc**

Append to `docs/ops/deploy-and-scheduling.md`:

```markdown
## Tenant runtime file cleanup

The Laravel scheduler runs `php artisan tenants:clear-runtime` daily at 04:00.
This deletes ephemeral secret materializer files older than 24 hours under
`storage/app/tenant_runtime/<tenant_id>/`. Files are recreated on demand by
`TenantSecretFile::materialize()`.

No VPS-side cron is needed beyond the existing scheduler entry that runs
`php artisan schedule:run` every minute.
```

- [ ] **Step 4: Commit**

```bash
git add app/Console/Commands/TenantsClearRuntimeFiles.php routes/console.php docs/ops/deploy-and-scheduling.md
git commit -m "chore(ops): scheduled tenants:clear-runtime command + ops doc"
```

---

## Phase 11: End-to-end smoke test

### Task 11.1: Full-flow integration test

**Files:**
- Create: `tests/Feature/Tenancy/TenantFilesEndToEndTest.php`

- [ ] **Step 1: Write the smoke test**

```php
<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantFilesEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_lifecycle(): void
    {
        Bus::fake([PurgeTenantFiles::class]);

        $t = Tenant::create([
            'id' => '17171717-1717-1717-1717-171717171717',
            'name' => 'E2E', 'slug' => 'e2e',
            'status' => 'provisioning',
            'admin_email' => 'a@e2e.test',
            'data' => ['branding' => ['primary_color' => '#abc']],
        ]);

        // Upload secret
        $t->setSecret('fcm.service_account_json', '{"x":1}');

        // Upload logo + private cert
        tenancy()->initialize($t);
        Storage::disk('public')->putTracked(TenantPaths::brandingLogo(), str_repeat('p', 200));
        Storage::disk('private')->putTracked('certificates/c.pdf', str_repeat('q', 500));
        tenancy()->end();

        // Tenant must have flipped to active (checklist green)
        $this->assertSame('active', $t->fresh()->status);

        // Pre-auth public URL helper
        $this->assertSame(
            url("/storage/tenant{$t->id}/branding/logo.png"),
            tenant_public_url($t, 'branding/logo.png'),
        );

        // Cross-context signed URL works
        $tok = SignedFileToken::issue($t->id, 'private', 'certificates/c.pdf', ttl: 60);
        $this->get("/files/signed/{$tok}")->assertOk();

        // Quota counted (200 + 500 = 700)
        $this->assertSame(700, (int) $t->fresh()->storage_used_bytes);

        // Deletion dispatches the purge job
        $t->forceDelete();
        Bus::assertDispatched(PurgeTenantFiles::class, fn ($j) => $j->tenantId === $t->id);
    }
}
```

> Note: this is a happy-path smoke test. The detailed assertions live in earlier phase tests; this one proves the pieces compose.

- [ ] **Step 2: Run the entire suite**

Run: `php artisan test`
Expected: all pass.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Tenancy/TenantFilesEndToEndTest.php
git commit -m "test(tenancy): end-to-end smoke test for files+secrets lifecycle"
```

---

## Phase 12: Ship

### Task 12.1: Push branch and open PR

- [ ] **Step 1: Push**

```bash
git push -u origin feat/phase-3-tenant-files-secrets
```

- [ ] **Step 2: Open PR via gh**

```bash
gh pr create --base infra/docker-vps-prod --title "feat: Phase 3 — tenant files & secrets" --body "$(cat <<'EOF'
## Summary
Implements [docs/specs/2026-05-08-tenant-files-secrets-design.md](docs/specs/2026-05-08-tenant-files-secrets-design.md):
- Per-tenant secrets encrypted in central DB with audit log
- Tenant-aware FCM via materializer
- TenantPaths conventions + signed-URL controller for private files
- Quota tracking via putTracked/deleteTracked macros
- Provisioning auto-activation on checklist green
- Tenant deletion purges files + secrets
- Superadmin SecretsTab + SetupChecklist; admin BrandingTab
- Removed orphaned fewaoms_tenant_uploads volume

## Test plan
- [ ] `php artisan test` green
- [ ] Manually upload SA + logo for a fresh tenant via superadmin panel; verify auto-flip to active
- [ ] Verify push notification end-to-end for a tenant with FCM
- [ ] Verify push gracefully no-ops for a tenant without FCM
- [ ] Hit a signed URL for a private file; verify expiry
- [ ] Force-delete a tenant; verify storage dirs gone
EOF
)"
```

- [ ] **Step 3: Watch CI**

PR will not auto-deploy (deploy.yml is `production`-only). Once reviewed and merged into `production`, deploy fires.

---

## Out of scope (intentionally deferred)

- Backup tooling (separate spec)
- S3 migration tooling implementation (documented path only — see spec §4.10)
- Per-secret rotation policies / HSM integration
- File versioning / soft-delete for tenant uploads
- Anti-virus scanning on user uploads
- Image transformation pipeline
- Custom-domain-per-tenant routing
