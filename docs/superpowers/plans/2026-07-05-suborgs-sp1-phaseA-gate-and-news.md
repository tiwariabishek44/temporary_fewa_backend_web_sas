# Sub-Orgs SP1 · Phase A — Content Sharing Gate + News/Notices Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Make News & Notices suborg-aware through a single reusable **ContentSharingGate** (master→suborg / suborg→suborg / suborg→master policy matrix + per-item `share_scope`), proven end-to-end (admin authoring, public + API reads, master broadcast/override, zero-impact-when-off) — the pattern every later phase reuses.

**Architecture:** Builds on the shipped P0 skeleton (`SubOrgScope`, `BelongsToSubOrg`, `SubOrgContext`, `current_sub_org()`, `SubOrg`, `IdentifySubOrg`). Phase A adds: a `sub_org_sharing_policies` table + `ContentSharingGate` resolver; rewrites `SubOrgScope::apply()` to consult the gate; adds `sub_org_id` + `share_scope` to `News`/`Notice`; routes their public + API reads through the gate; a sharing-policy admin UI + a per-item share control + a master approval queue.

**Tech Stack:** Laravel 12, Livewire 3, stancl/tenancy v3 (DB-per-tenant, MySQL), PHPUnit. Custom permissions-first RBAC.

## SP1 phase roadmap (this plan = Phase A only)
- **Phase A (this plan):** gate core + News/Notices. ← execute now
- **Phase B:** fan-out to Events, Custom Pages, Activities, Media, Downloads, Banners, Press Releases, Board Members + HomeFeed/SDUI suborg dimension.
- **Phase D:** nested-host resolver + reserved-label guard + `IdentifySubOrg` API-group wiring.
- **Phase E:** `*.<tenant>.fewaoms.com` wildcard TLS (acme.sh Cloudflare DNS-01) + nginx automation.
- **Phase F:** `sotest` staging demo (provision, enable, UAE/Japan, seed, browser-verify, rollback drill, teardown).
(Each subsequent phase gets its own plan written from Phase A's realized interfaces.)

## Global Constraints
- **Zero-impact when off (non-negotiable):** additive/nullable/un-backfilled columns; `SubOrgScope`/gate are a **no-op when `current_sub_org()` is null**; nothing changes for a tenant with the module off. Regression-gated (Task 13).
- **Reads via the global scope only** — never ad-hoc `where('sub_org_id', …)` in controllers/services. The `BelongsToSubOrg` global scope + `ContentSharingGate` do the filtering.
- **Writers stamp `sub_org_id`** from `current_sub_org()` (P0 trait `creating` hook) — a suborg admin's content is auto-owned; a master admin's defaults to `NULL` (master).
- **DB-per-tenant:** content tables + `sub_org_sharing_policies` are **tenant** migrations (`database/migrations/tenant/`). Reversible `down()`; index FKs; document enum values.
- **Custom RBAC:** master-only surfaces gated by `admin.permission:suborgs.manage` + `isMasterAdmin()`; suborg admins scoped by `admin_users.sub_org_id`.
- **API-tester sync (non-negotiable):** any `/api/v1/*` route add/change updates `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit.
- **Tenant tests:** use `Tests\Concerns\RefreshTwoDatabases` + `Tests\Feature\Tenancy\CreatesTenant`, run inside `$tenant->run()`. Task 1 fixes the tenant-connection transaction leak so per-test `DB::delete` workarounds are no longer needed.
- **Auto-backgrounded tests:** the harness auto-backgrounds slow (~60-150s migrate:fresh) test runs. If a `php artisan test …` returns `Command running in background with ID: XXXX`, block on its output file (`until grep -qE "Tests:|FAIL|Error" <file>; do sleep 5; done; tail -20 <file>`) — do NOT wait for a notification. Run one focused test at a time, foreground, suborg/content slice only.
- **Branch/commit:** work on `feature/suborgs-sp1`; verify branch in the same bash invocation as every commit; stage explicit paths only (never `git add -A`); never commit `phpunit.xml`/`.env`/`database/schema/*` (schema dump regenerated once at SP1 wrap).

---

## File Structure

**Created:**
- `database/migrations/tenant/2026_07_05_000001_create_sub_org_sharing_policies_table.php`
- `app/Models/SubOrgSharingPolicy.php`
- `database/seeders/SubOrgSharingPolicySeeder.php` — per-module directional defaults.
- `app/Support/SubOrgs/ContentSharingGate.php` — the resolver.
- `app/Support/SubOrgs/OwnerScope.php` — small value object the gate returns.
- `app/Support/SubOrgs/SharesContent.php` — trait adding `share_scope` cast + stamping (composes with `BelongsToSubOrg`).
- `database/migrations/tenant/2026_07_05_000002_add_sub_org_scoping_to_news_table.php`
- `database/migrations/tenant/2026_07_05_000003_add_sub_org_scoping_to_notices_table.php`
- `app/Livewire/Admin/SubOrgs/SharingPolicyPage.php` (+ view) — the matrix editor.
- `app/Livewire/Admin/SubOrgs/ContentApprovalQueue.php` (+ view) — `submitted_up` approvals.
- `resources/views/components/admin/suborg-share-scope.blade.php` — shared per-item control.
- `tests/Feature/SubOrgs/ContentSharingGateTest.php`, `NewsSubOrgScopingTest.php`, `NoticeSubOrgScopingTest.php`, `SharingPolicyPageTest.php`, `ContentApprovalQueueTest.php`, and extends `ZeroImpactWhenDisabledTest.php`.

**Modified:**
- `tests/Concerns/RefreshTwoDatabases.php` — wrap the stancl `tenant` connection in a transaction (Task 1).
- `app/Support/SubOrgs/SubOrgScope.php` — consult the gate.
- `app/Models/News.php`, `app/Models/Notice.php` — add `BelongsToSubOrg` + `SharesContent`.
- `app/Services/PublicSite/Newsroom.php`, `app/Services/PublicSite/NoticeBoard.php` — reads inherit the scope (verify no scope-bypass).
- `app/Http/Controllers/Api/V1/News/NewsController.php`, `.../Notices/NoticeController.php` — inherit the scope.
- `app/Livewire/Admin/Cms/NewsForm.php`, `NoticeForm.php` (+ views) — the share-scope control.
- `routes/tenant-web.php` — routes for the sharing-policy page + approval queue.
- `app/Support/Navigation/AdminNavBuilder.php` — nav entries (module-gated, master-only).

---

## Task 1: Fix the tenant-connection test-isolation leak

**Why:** P0 found `RefreshTwoDatabases` only wraps `[null, 'central']`; writes inside `$tenant->run()` (stancl `tenant` connection) commit and leak across test methods. Fixing it first keeps every later Phase-A test order-independent and retires the `DB::table(...)->delete()` workarounds.

**Files:**
- Modify: `tests/Concerns/RefreshTwoDatabases.php`
- Test: `tests/Feature/SubOrgs/TenantConnectionIsolationTest.php`

**Interfaces:**
- Produces: tenant-DB writes inside `$tenant->run()` roll back between test methods (no leak).

- [ ] **Step 1: Write the failing test** — two methods that each create a `SubOrg` inside `$tenant->run()` with `max_suborgs=1` and assert exactly one exists; if the leak persists, the second fails on the cap.

```php
<?php
namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class TenantConnectionIsolationTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_first_method_creates_one_suborg(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 1]);
        $t->run(fn () => SubOrg::create(['slug' => 'x', 'name_en' => 'X', 'status' => 'active']));
        $t->run(fn () => $this->assertSame(1, SubOrg::withoutGlobalScopes()->count()));
    }

    public function test_second_method_also_sees_a_clean_tenant_db(): void
    {
        // If the first method leaked, this tenant's sub_orgs already has a row
        // and this create trips the cap. With the fix it starts clean.
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 1]);
        $t->run(fn () => SubOrg::create(['slug' => 'y', 'name_en' => 'Y', 'status' => 'active']));
        $t->run(fn () => $this->assertSame(1, SubOrg::withoutGlobalScopes()->count()));
    }
}
```

- [ ] **Step 2: Run to verify current behavior.** Run `php artisan test tests/Feature/SubOrgs/TenantConnectionIsolationTest.php`. READ `tests/Concerns/RefreshTwoDatabases.php` first: it defines `connectionsToTransact()` returning `[null, 'central']`. Determine the stancl tenant connection name at test time (it is the default connection stancl points at the tenant DB — likely `'tenant'` or the resolved name). If both tests already pass (because the test tenant DB == default connection and IS wrapped), this trait may already be safe in this harness — in that case, mark Task 1 DONE_WITH_CONCERNS noting the leak did not reproduce and skip the change. Otherwise proceed.

- [ ] **Step 3: Wrap the tenant connection.** Add the stancl tenant connection to `connectionsToTransact()` (and/or begin a transaction on `tenancy()->initialized` via the tenancy-bootstrapped event and roll it back on tenancy-ended), so tenant-DB writes are transactional per test. Mirror how the base `RefreshDatabase` wraps connections. Keep central + default wrapping unchanged.

- [ ] **Step 4: Run to verify pass.** `php artisan test tests/Feature/SubOrgs/TenantConnectionIsolationTest.php` → 2 passed. Then run the existing suborg slice `php artisan test tests/Feature/SubOrgs` to confirm no regression (the P0 tests still pass; the `DB::delete` workarounds become redundant but harmless).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/suborgs-sp1" ] || { echo "ABORT"; exit 1; }
git add tests/Concerns/RefreshTwoDatabases.php tests/Feature/SubOrgs/TenantConnectionIsolationTest.php
git commit -m "test(suborgs): wrap stancl tenant connection in a transaction (no cross-test leak)"
```

---

## Task 2: `sub_org_sharing_policies` table + model + seeder

**Files:**
- Create: `database/migrations/tenant/2026_07_05_000001_create_sub_org_sharing_policies_table.php`
- Create: `app/Models/SubOrgSharingPolicy.php`
- Create: `database/seeders/SubOrgSharingPolicySeeder.php`
- Test: `tests/Feature/SubOrgs/SubOrgSharingPolicyTest.php`

**Interfaces:**
- Produces: `SubOrgSharingPolicy` (tenant DB) with `module_key`, `direction` ∈ {`master_to_suborg`,`suborg_to_suborg`,`suborg_to_master`}, `mode` ∈ {`allow`,`deny`,`on_approval`}. `SubOrgSharingPolicy::mode(string $module, string $direction): string` returns the mode (default from config when no row). Seeder is idempotent.

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\SubOrgs;

use App\Models\SubOrgSharingPolicy;
use Database\Seeders\SubOrgSharingPolicySeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class SubOrgSharingPolicyTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_seeds_news_defaults_idempotently(): void
    {
        $this->createTestTenant()->run(function () {
            (new SubOrgSharingPolicySeeder())->run();
            (new SubOrgSharingPolicySeeder())->run();

            $this->assertSame('allow', SubOrgSharingPolicy::mode('news', 'master_to_suborg'));
            $this->assertSame('deny', SubOrgSharingPolicy::mode('news', 'suborg_to_suborg'));
            $this->assertSame('on_approval', SubOrgSharingPolicy::mode('news', 'suborg_to_master'));
            $this->assertSame(1, SubOrgSharingPolicy::where('module_key', 'news')->where('direction', 'master_to_suborg')->count());
        });
    }

    public function test_mode_falls_back_to_config_default_when_no_row(): void
    {
        $this->createTestTenant()->run(function () {
            $this->assertSame('deny', SubOrgSharingPolicy::mode('news', 'suborg_to_suborg'));
        });
    }
}
```

- [ ] **Step 2: Run to verify it fails.** `php artisan test tests/Feature/SubOrgs/SubOrgSharingPolicyTest.php` → FAIL (missing).

- [ ] **Step 3: Migration.**

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_org_sharing_policies', function (Blueprint $table) {
            $table->id();
            $table->string('module_key');                 // e.g. news, notices, events
            // direction: master_to_suborg | suborg_to_suborg | suborg_to_master
            $table->string('direction');
            // mode: allow | deny | on_approval
            $table->string('mode')->default('deny');
            $table->timestamps();
            $table->unique(['module_key', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_org_sharing_policies');
    }
};
```

- [ ] **Step 4: Model + defaults.** Read `config/modules.php` and add a `suborg_sharing_defaults` map to config (or a `config/suborgs.php`) with the P0 spec §7 per-module directional defaults (news/notices: allow/deny/on_approval; etc.). Then:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubOrgSharingPolicy extends Model
{
    protected $table = 'sub_org_sharing_policies';
    protected $fillable = ['module_key', 'direction', 'mode'];

    public const DIRECTIONS = ['master_to_suborg', 'suborg_to_suborg', 'suborg_to_master'];
    public const MODES = ['allow', 'deny', 'on_approval'];

    public static function mode(string $module, string $direction): string
    {
        $row = static::query()->where('module_key', $module)->where('direction', $direction)->value('mode');
        if ($row !== null) {
            return $row;
        }
        return (string) config("suborgs.sharing_defaults.{$module}.{$direction}", 'deny');
    }
}
```

- [ ] **Step 5: Seeder** (idempotent `updateOrCreate` over the config defaults map). Mirror an existing per-module seeder's style.

```php
<?php
namespace Database\Seeders;

use App\Models\SubOrgSharingPolicy;
use Illuminate\Database\Seeder;

class SubOrgSharingPolicySeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('suborgs.sharing_defaults', []) as $module => $dirs) {
            foreach ($dirs as $direction => $mode) {
                SubOrgSharingPolicy::updateOrCreate(
                    ['module_key' => $module, 'direction' => $direction],
                    ['mode' => $mode],
                );
            }
        }
    }
}
```

- [ ] **Step 6: Run to verify pass** → 2 passed.
- [ ] **Step 7: Commit** (explicit paths: migration, model, seeder, config, test).

```bash
[ "$(git branch --show-current)" = "feature/suborgs-sp1" ] || { echo ABORT; exit 1; }
git add database/migrations/tenant/2026_07_05_000001_create_sub_org_sharing_policies_table.php app/Models/SubOrgSharingPolicy.php database/seeders/SubOrgSharingPolicySeeder.php config/suborgs.php tests/Feature/SubOrgs/SubOrgSharingPolicyTest.php
git commit -m "feat(suborgs): sub_org_sharing_policies table + model + idempotent defaults seeder"
```

---

## Task 3: `ContentSharingGate` + `OwnerScope`

**Files:**
- Create: `app/Support/SubOrgs/OwnerScope.php`, `app/Support/SubOrgs/ContentSharingGate.php`
- Test: `tests/Feature/SubOrgs/ContentSharingGateTest.php`

**Interfaces:**
- Consumes: `SubOrgSharingPolicy::mode()`, `current_sub_org()`, per-row `share_scope` (Task 5).
- Produces: `ContentSharingGate::visibleOwnerScope(string $module, ?SubOrg $viewer): OwnerScope`. `OwnerScope` has `includeMaster: bool` (viewer sees master-owned rows), `ownerIds: int[]` (suborg owner ids visible incl. the viewer's own), and `applies: bool` (false ⇒ no scoping, i.e. no active suborg). `OwnerScope::noScope(): self` (applies=false).

- [ ] **Step 1: Write the failing test** — cover: no viewer ⇒ `applies=false`; viewer with M→S allow ⇒ `includeMaster=true` + own id; M→S deny ⇒ `includeMaster=false`; S→S allow ⇒ sibling ids included; S→S deny ⇒ only own id.

```php
<?php
namespace Tests\Feature\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\SubOrgs\ContentSharingGate;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ContentSharingGateTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_no_viewer_means_no_scope(): void
    {
        $this->createTestTenant()->run(function () {
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', null);
            $this->assertFalse($scope->applies);
        });
    }

    public function test_master_broadcast_and_own_but_not_sibling_by_default(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            // news defaults: M->S allow, S->S deny
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertTrue($scope->applies);
            $this->assertTrue($scope->includeMaster);          // M->S allow
            $this->assertcontains($uae->id, $scope->ownerIds); // own
            $this->assertCount(1, $scope->ownerIds);           // no siblings (S->S deny)
        });
    }

    public function test_sibling_visible_when_suborg_to_suborg_allowed(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            $jpn = SubOrg::create(['slug' => 'jpn', 'name_en' => 'Japan', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'suborg_to_suborg'], ['mode' => 'allow']);
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertEqualsCanonicalizing([$uae->id, $jpn->id], $scope->ownerIds);
        });
    }

    public function test_master_broadcast_hidden_when_denied(): void
    {
        $t = $this->createTestTenant();
        $t->update(['max_suborgs' => 5]);
        $t->run(function () {
            $uae = SubOrg::create(['slug' => 'uae', 'name_en' => 'UAE', 'status' => 'active']);
            SubOrgSharingPolicy::updateOrCreate(['module_key' => 'news', 'direction' => 'master_to_suborg'], ['mode' => 'deny']);
            $scope = app(ContentSharingGate::class)->visibleOwnerScope('news', $uae->fresh());
            $this->assertFalse($scope->includeMaster);
        });
    }
}
```

- [ ] **Step 2: Run to verify it fails.**
- [ ] **Step 3: `OwnerScope` value object.**

```php
<?php
namespace App\Support\SubOrgs;

class OwnerScope
{
    /** @param int[] $ownerIds */
    public function __construct(
        public readonly bool $applies,
        public readonly bool $includeMaster,
        public readonly array $ownerIds,
    ) {}

    public static function noScope(): self
    {
        return new self(applies: false, includeMaster: true, ownerIds: []);
    }
}
```

- [ ] **Step 4: `ContentSharingGate`.**

```php
<?php
namespace App\Support\SubOrgs;

use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;

class ContentSharingGate
{
    /**
     * Which content owners are visible to $viewer for $module.
     * Phase A: policy-level (per-item share_scope narrowing lands in Task 5+).
     */
    public function visibleOwnerScope(string $module, ?SubOrg $viewer): OwnerScope
    {
        if ($viewer === null) {
            return OwnerScope::noScope(); // master context / no active suborg -> no scoping
        }

        $ownerIds = [$viewer->id]; // always sees its own

        if (SubOrgSharingPolicy::mode($module, 'suborg_to_suborg') === 'allow') {
            $siblings = SubOrg::query()->where('id', '!=', $viewer->id)->pluck('id')->all();
            $ownerIds = array_merge($ownerIds, $siblings);
        }

        $includeMaster = SubOrgSharingPolicy::mode($module, 'master_to_suborg') !== 'deny';

        return new OwnerScope(applies: true, includeMaster: $includeMaster, ownerIds: array_values(array_unique($ownerIds)));
    }
}
```

- [ ] **Step 5: Run to verify pass** → all cases green.
- [ ] **Step 6: Commit** (`app/Support/SubOrgs/OwnerScope.php`, `ContentSharingGate.php`, the test).

---

## Task 4: Rewrite `SubOrgScope::apply()` to use the gate

**Files:**
- Modify: `app/Support/SubOrgs/SubOrgScope.php`
- Test: `tests/Feature/SubOrgs/SubOrgScopeGateTest.php` (uses the in-memory `scoped_things`-style harness from P0's `SubOrgScopeTest`, extended: rows owned by master(null)/uae/jpn, module keyed).

**Interfaces:**
- Consumes: `ContentSharingGate::visibleOwnerScope()`, and the model's module key. Add a `subOrgModuleKey(): string` method requirement to `BelongsToSubOrg` consumers (default from a model property `protected string $subOrgModule`).
- Produces: `SubOrgScope` filters to `(sub_org_id IN ownerIds) OR (includeMaster AND sub_org_id IS NULL)` when the gate `applies`; **no-op when it doesn't** (null viewer).

- [ ] **Step 1: Write the failing test** — mirror P0's `SubOrgScopeTest` in-memory model but give it `$subOrgModule = 'news'`; assert: null viewer ⇒ all rows (no-op); uae viewer with defaults ⇒ master + uae rows, not jpn; policy S→S allow ⇒ + jpn; M→S deny ⇒ master rows excluded. (Reuse the mutation-testing rigor the P0 reviewer used.)

- [ ] **Step 2: Run to verify it fails.**
- [ ] **Step 3: Rewrite `apply()`** to call the gate:

```php
public function apply(Builder $builder, Model $model): void
{
    $viewer = current_sub_org();
    $scope = app(\App\Support\SubOrgs\ContentSharingGate::class)
        ->visibleOwnerScope($model->subOrgModuleKey(), $viewer);

    if (! $scope->applies) {
        return; // zero-impact: no active suborg -> no constraint
    }

    $col = $model->getTable().'.sub_org_id';
    $builder->where(function (Builder $q) use ($scope, $col) {
        if ($scope->ownerIds !== []) {
            $q->whereIn($col, $scope->ownerIds);
        } else {
            $q->whereRaw('1 = 0'); // active suborg but no owner ids -> only master (below) if allowed
        }
        if ($scope->includeMaster) {
            $q->orWhereNull($col);
        }
    });
}
```

Add to `BelongsToSubOrg` (P0 trait): `public function subOrgModuleKey(): string { return $this->subOrgModule ?? 'default'; }` and require consumers to set `protected string $subOrgModule`.

- [ ] **Step 4: Run to verify pass** (incl. the null-viewer no-op — the zero-impact invariant).
- [ ] **Step 5: Commit.**

---

## Task 5: `share_scope` per-item override + `SharesContent` trait

**Files:**
- Create: `app/Support/SubOrgs/SharesContent.php`
- Test: `tests/Feature/SubOrgs/ShareScopeTest.php`

**Interfaces:**
- Produces: content models `use SharesContent` (composes with `BelongsToSubOrg`) → casts `share_scope` (string) + `share_targets` (json, nullable) and defaults on create (master author ⇒ `master_all`; suborg author ⇒ `suborg_private`). Gate/scope refine visibility by `share_scope` (master_only hidden from suborgs; master_selected limited to listed ids; suborg_shared adds targets when S→S allows).

- [ ] **Step 1..N (TDD):** test that a master-authored News with `share_scope=master_only` is NOT visible to a suborg viewer even when M→S allow; `master_selected` with `share_targets=[uae]` is visible to uae but not jpn; a suborg's `suborg_private` item is invisible to siblings even when S→S allow, while `suborg_shared` with targets is visible. Implement the trait (casts + `creating` default based on `current_sub_org()`), and extend `ContentSharingGate`/`SubOrgScope` to apply the per-item narrowing (add a `whereItemShareScope` closure the scope applies alongside the owner filter). Full code for the trait + the gate extension; commit.

*(This task refines Task 3/4's owner-level filter with the per-item layer — the reviewer must confirm the two compose correctly and the null-viewer no-op still holds.)*

---

## Task 6: Scope `News`

**Files:**
- Create: `database/migrations/tenant/2026_07_05_000002_add_sub_org_scoping_to_news_table.php`
- Modify: `app/Models/News.php`
- Test: `tests/Feature/SubOrgs/NewsSubOrgScopingTest.php`

**Interfaces:**
- Produces: `news.sub_org_id` (nullable, indexed) + `share_scope`/`share_targets`; `News` uses `BelongsToSubOrg` + `SharesContent` with `protected string $subOrgModule = 'news'`.

- [ ] **Step 1:** READ `app/Models/News.php` + the news migration to confirm the exact table name (`news`) and fillable. Write the failing test: seed a master News + a UAE News + a Japan News (inside `$tenant->run()`, set `SubOrgContext` to UAE); assert `News::all()` returns master + UAE, not Japan; with no context, returns all 3 (no-op).
- [ ] **Step 2:** Run → fail.
- [ ] **Step 3:** Migration (nullable `sub_org_id` indexed + `share_scope` string default `master_all` + `share_targets` json nullable). Add the traits + `$subOrgModule` + fillable entries to `News`.
- [ ] **Step 4:** Run → pass. Add a **leak test**: UAE viewer cannot read Japan's News (assert absent).
- [ ] **Step 5:** Commit (migration, model, test).

---

## Task 7: Scope `Notice`

Identical shape to Task 6 for `Notice` (`app/Models/Notice.php`, `notices` table, `$subOrgModule = 'notices'`). Full TDD (own+master, leak test, no-op). Commit.

---

## Task 8: Route News/Notice PUBLIC reads through the gate

**Files:**
- Modify (verify no scope-bypass): `app/Services/PublicSite/Newsroom.php`, `app/Services/PublicSite/NoticeBoard.php`
- Test: `tests/Feature/SubOrgs/PublicContentScopingTest.php`

**Interfaces:**
- Consumes: the global scope on `News`/`Notice` (Tasks 6-7). Produces: public read services return gate-scoped results when a suborg context is active; identical output when not.

- [ ] **Step 1:** READ `Newsroom`/`NoticeBoard`. Confirm they query via the Eloquent models (so the global scope already applies) and do NOT use `withoutGlobalScopes()` or a raw query that bypasses it. Write a feature test: with UAE context, `Newsroom::…` returns master + UAE items only; with no context, returns all.
- [ ] **Step 2-4:** If a service bypasses the scope, fix it to go through the model. Also add the **suborg dimension to the `TenantCache` cache keys** in these services (else a suborg serves the master's cached list) — add `current_sub_org()?->id` to `cacheKey()`/`versionHash()`. Run → pass.
- [ ] **Step 5:** Commit.

---

## Task 9: Route News/Notice API reads through the gate

**Files:**
- Modify (verify): `app/Http/Controllers/Api/V1/News/NewsController.php`, `.../Notices/NoticeController.php`
- Test: `tests/Feature/SubOrgs/ApiContentScopingTest.php`

**Interfaces:**
- Produces: `/api/v1/news`, `/api/v1/notices` return gate-scoped items for the active suborg. Suborg resolved from host (real) or `X-Sub-Org` header (test/dev only — a small middleware that sets `SubOrgContext` from the header **when the module is enabled**, for testing before nested-host routing exists in Phase D).

- [ ] **Step 1:** Add a dev/test `X-Sub-Org` resolution path (guarded: only sets context if the tenant has the suborgs module enabled AND the id resolves to a real active suborg). READ the API controllers; confirm they use the models (scope applies). Write feature tests hitting the endpoints with the header set to UAE vs unset. NOTE: per memory, tenant-API tests may 404 locally without tenant context — mirror an existing passing `/api/v1/*` test's setup (or verify via the service layer if the HTTP route can't resolve in the harness).
- [ ] **Step 2-4:** Implement + run. **API-tester sync:** if the `X-Sub-Org` behavior or any route changed, update `ApiEndpointDescriptionsSeeder`.
- [ ] **Step 5:** Commit.

---

## Task 10: Sharing-policy matrix admin UI

**Files:**
- Create: `app/Livewire/Admin/SubOrgs/SharingPolicyPage.php` (+ view)
- Modify: `routes/tenant-web.php`, `app/Support/Navigation/AdminNavBuilder.php`
- Test: `tests/Feature/SubOrgs/SharingPolicyPageTest.php`

**Interfaces:**
- Produces: `/admin/sub-orgs/sharing` (gated `module:suborgs` + `admin.permission:suborgs.manage`, master-only via `isMasterAdmin()`), a module × direction grid of `mode` selectors persisting to `SubOrgSharingPolicy`.

- [ ] TDD (mirror P0's `SubOrgAdminUiTest` idioms — HTTP-smoke module-gate + master-only 403 + a Livewire save test asserting a policy row updates). Implement the Livewire component + view (admin design tokens, bilingual labels), route, nav entry. Commit.

---

## Task 11: Per-item share-scope control on News/Notice forms

**Files:**
- Create: `resources/views/components/admin/suborg-share-scope.blade.php`
- Modify: `app/Livewire/Admin/Cms/NewsForm.php`, `NoticeForm.php` (+ their views)
- Test: `tests/Feature/SubOrgs/ContentShareScopeFormTest.php`

**Interfaces:**
- Produces: a shared Blade control bound to `share_scope`/`share_targets`; master authors see `master_all|master_selected|master_only`; suborg authors see `suborg_private|suborg_shared|submitted_up` (options gated by policy). Only rendered when the suborgs module is enabled (else the forms are byte-identical — zero-impact).

- [ ] TDD: a master saving a News with `master_selected` + targets persists them; a suborg admin's form defaults to `suborg_private` and cannot pick master options; with the module off the control is absent and the form saves unchanged. Implement; commit.

---

## Task 12: Master approval queue (`submitted_up`)

**Files:**
- Create: `app/Livewire/Admin/SubOrgs/ContentApprovalQueue.php` (+ view)
- Modify: `routes/tenant-web.php`, `AdminNavBuilder.php`
- Test: `tests/Feature/SubOrgs/ContentApprovalQueueTest.php`

**Interfaces:**
- Produces: `/admin/sub-orgs/approvals` (master-only): lists content items with `share_scope=submitted_up` across modules; approve → item becomes master-visible/broadcastable (set `share_scope=master_all` or a dedicated approved flag); reject → back to `suborg_private`. Only items whose module's S→M policy is `on_approval` appear.

- [ ] TDD: a suborg-submitted News (`submitted_up`) appears in the queue; master approve makes it visible to a sibling; reject hides it. Implement; commit.

---

## Task 13: Zero-impact regression extension

**Files:**
- Modify: `tests/Feature/SubOrgs/ZeroImpactWhenDisabledTest.php`
- Test: same file.

**Interfaces:**
- Produces: proof that with the suborgs module OFF, `News`/`Notice` reads (model, `Newsroom`/`NoticeBoard`, API), the admin forms, and `HomeFeedService::build()` return identical output to before Phase A — the gate/scope never engage.

- [ ] Add assertions: with no active suborg and the module off, `News::all()`/`Notice::all()` return all rows (scope no-op), the public services return the same shape, and the share-scope control is absent from the forms. Run the full `tests/Feature/SubOrgs` slice → all green. Commit.

---

## Self-Review

**Spec coverage (Phase A slice of SP1 spec):**
- Content scoping on News/Notices (§3) → Tasks 6,7. ✅
- `ContentSharingGate` + policy matrix + per-item `share_scope` (§4) → Tasks 2,3,4,5. ✅
- Public + API reads through the gate + cache dimension (§4.3,§7) → Tasks 8,9. ✅
- Sharing-policy admin UI (§6) → Task 10; per-item control → Task 11; approval queue (§4.4,§6) → Task 12. ✅
- Zero-impact preservation (§4.5,§9) → Tasks 4 (no-op), 13 (regression). ✅
- Test-isolation fix (§9) → Task 1. ✅
- **Deferred to later Phase-A-of-SP1 phases (correctly not here):** other content models (Phase B), nested-host routing/reserved-label/API host-resolution (Phase D — Task 9 uses a test-only `X-Sub-Org` header as the interim), wildcard TLS (Phase E), sotest demo (Phase F).

**Placeholder scan:** Tasks 5, 7, 10, 11, 12 use a "TDD: …" prose form rather than full verbatim code for every step — deliberately, because (a) their exact code depends on model/form internals the implementer must read (News/NoticeForm), and (b) they repeat the shape of fully-coded Tasks 3/4/6. Each still names exact files, interfaces, the test cases to write, and the acceptance behavior. The implementer subagent reads the real files; the reviewer verifies. Core novel pieces (gate, scope rewrite, policy table, News scoping) ARE fully coded.

**Type consistency:** `ContentSharingGate::visibleOwnerScope(string,?SubOrg): OwnerScope`; `OwnerScope{applies,includeMaster,ownerIds}`; `SubOrgSharingPolicy::mode(string,string): string`; `subOrgModuleKey()`/`$subOrgModule`; `share_scope`/`share_targets` — used consistently across Tasks 2-13.

**Accuracy anchors the implementer MUST verify before coding:** exact `News`/`Notice` table + model + fillable; `Newsroom`/`NoticeBoard` query shape (no `withoutGlobalScopes` bypass); the `NewsController`/`NoticeController` read path; the tenant-connection name in `RefreshTwoDatabases`; the admin Livewire idioms (mirror P0 `SubOrgAdminUiTest` + an existing CMS form).
