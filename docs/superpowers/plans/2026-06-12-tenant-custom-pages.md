# Tenant Custom Pages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Superadmin authors arbitrary rich-text pages per tenant (new "Pages" tab on Tenant Detail); each page renders publicly at `/pages/{slug}` on the tenant's domain and is pickable in the tenant-admin menu builder.

**Architecture:** Generalizes the existing Legal-tab pattern — central-DB table `tenant_custom_pages` keyed by `tenant_id`, Trix editor in the superadmin `TenantDetail` Livewire component, Purifier `richtext` sanitization on save, public controller resolving `tenant('id') + slug`. Menu integration adds dynamic `custom:{slug}` page keys to `MenuTree` / `NavLinkResolver`.

**Tech Stack:** Laravel 11, Livewire 3, Trix (self-hosted at `public/vendor/trix/`), mews/purifier, stancl/tenancy, MySQL (central connection), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-06-12-tenant-custom-pages-design.md`

**Worktree:** `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/.worktrees/feature-tenant-custom-pages`, branch `feature/tenant-custom-pages`. ALL paths below are relative to this worktree root. NEVER run commands in the main checkout (`web/`) or sibling worktrees.

**Commit rule (every commit):** chain the branch guard and stage explicit paths only — never `git add -A` or `git add .`:

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add <explicit paths>
git commit -m "..."
```

**NEVER stage `phpunit.xml`** — Task 0 modifies it locally for the per-worktree test DBs.

**NEVER run `composer dump-autoload` from this worktree** if vendor is shared/symlinked (it would repoint the shared autoloader). `composer install` creating a worktree-local `vendor/` is fine.

---

### Task 0: Worktree environment setup

**Files:**
- Copy (not in git): `.env` from main checkout
- Modify locally (NEVER COMMIT): `phpunit.xml`

- [ ] **Step 1: Copy .env from the main checkout**

```bash
cp /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/.env .env
```

- [ ] **Step 2: Install vendor (worktree-local)**

```bash
composer install --no-interaction --quiet
```

Expected: exits 0, `vendor/` exists in the worktree. If composer fails on a PHP platform check, retry with `composer install --no-interaction --ignore-platform-req=php`.

- [ ] **Step 3: Create the per-worktree test DB pair**

Naming follows the existing `lak_<feature>_central` / `lak_<feature>_tenant` convention (verified free as of 2026-06-12):

```bash
mysql -u database_user -p'Suxen++' -h 127.0.0.1 -e "CREATE DATABASE IF NOT EXISTS lak_custompages_central; CREATE DATABASE IF NOT EXISTS lak_custompages_tenant;"
```

- [ ] **Step 4: Point this worktree's phpunit.xml at the new DBs (local-only edit)**

In `phpunit.xml`, change:
- `<env name="DB_DATABASE" value="lak_101"/>` → `value="lak_custompages_tenant"`
- `<env name="DB_CENTRAL_DATABASE" value="lak_100"/>` → `value="lak_custompages_central"`

Do NOT commit this file at any point.

- [ ] **Step 5: Smoke-run one existing test to validate the harness**

```bash
php artisan test --filter=test_save_privacy_persists_and_strips_script_payload
```

Expected: PASS (1 test). If it fails on migrations, the DB pair is misconfigured — fix before continuing.

---

### Task 1: Central migration + `TenantCustomPage` model

**Files:**
- Create: `database/migrations/2026_06_12_100000_create_tenant_custom_pages_table.php`
- Create: `app/Models/TenantCustomPage.php`
- Create: `tests/Feature/Superadmin/TenantCustomPagesTest.php` (started here, extended in later tasks)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Superadmin/TenantCustomPagesTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Superadmin;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantCustomPage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Covers the per-tenant Custom Pages feature (superadmin-authored rich-text
 * pages, central tenant_custom_pages table — same storage pattern as
 * TenantLegalDocument).
 */
class TenantCustomPagesTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('pagesco');

        $this->actingAs(SuperadminUser::create([
            'name' => 'Sup', 'email' => 'sup@b.c',
            'password' => bcrypt('x'), 'is_active' => true,
        ]), 'superadmin');
    }

    // -- Model + schema -----------------------------------------------------

    public function test_model_persists_on_central_connection_with_published_scope(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History',
            'slug' => 'our-history',
            'body' => '<p>Founded long ago.</p>',
            'is_published' => true,
        ]);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Draft Page',
            'slug' => 'draft-page',
            'is_published' => false,
        ]);

        $this->assertDatabaseHas('tenant_custom_pages', [
            'tenant_id' => $this->tenant->getKey(),
            'slug' => 'our-history',
        ], 'central');

        $published = TenantCustomPage::query()
            ->publishedFor((string) $this->tenant->getKey())
            ->pluck('slug')->all();

        $this->assertSame(['our-history'], $published);

        $found = TenantCustomPage::findPublished((string) $this->tenant->getKey(), 'our-history');
        $this->assertNotNull($found);
        $this->assertSame('Our History', $found->title);
        $this->assertTrue($found->is_published);

        $this->assertNull(TenantCustomPage::findPublished((string) $this->tenant->getKey(), 'draft-page'));
    }

    public function test_slug_is_unique_per_tenant_but_reusable_across_tenants(): void
    {
        $other = $this->createTestTenant('otherpagesco');

        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'A', 'slug' => 'shared-slug', 'is_published' => true,
        ]);

        // Same slug on another tenant: allowed.
        TenantCustomPage::create([
            'tenant_id' => $other->getKey(),
            'title' => 'B', 'slug' => 'shared-slug', 'is_published' => true,
        ]);

        $this->assertSame(2, TenantCustomPage::query()->where('slug', 'shared-slug')->count());

        // Same slug on the SAME tenant: DB-level unique violation.
        $this->expectException(\Illuminate\Database\QueryException::class);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'C', 'slug' => 'shared-slug', 'is_published' => true,
        ]);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: FAIL — `Class "App\Models\TenantCustomPage" not found`.

- [ ] **Step 3: Create the migration**

Create `database/migrations/2026_06_12_100000_create_tenant_custom_pages_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central table holding superadmin-authored per-tenant custom pages (arbitrary
 * rich-text pages rendered publicly at /pages/{slug} on the tenant domain).
 * Lives on the CENTRAL connection, keyed by tenant_id, so one migration covers
 * every existing tenant without a tenants:migrate fan-out or
 * tenants:dump-schema regeneration — same pattern as tenant_legal_documents.
 */
return new class extends Migration
{
    /**
     * The central connection so this table is created alongside the tenants /
     * superadmin_users tables rather than inside any per-tenant database.
     */
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('tenant_custom_pages', function (Blueprint $table) {
            $table->id();

            // FK target: tenants.id is a string PK (see create_tenants_table).
            $table->string('tenant_id');
            $table->string('title', 150);
            $table->string('slug', 100);
            $table->longText('body')->nullable(); // sanitized HTML
            $table->boolean('is_published')->default(false);
            $table->unsignedBigInteger('updated_by')->nullable(); // superadmin_users.id

            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            $table->index('tenant_id');

            $table->foreign('tenant_id')
                ->references('id')->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_custom_pages');
    }
};
```

- [ ] **Step 4: Create the model**

Create `app/Models/TenantCustomPage.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Superadmin-authored custom page for a single tenant, rendered publicly at
 * /pages/{slug} on the tenant's domain. Stored on the CENTRAL connection —
 * mirrors TenantLegalDocument — keyed by tenant_id + slug so a single central
 * migration serves every tenant without per-tenant DB writes.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $title
 * @property string $slug lowercase kebab, unique per tenant
 * @property string|null $body sanitized HTML (Purifier richtext profile)
 * @property bool $is_published draft pages 404 publicly
 * @property int|null $updated_by superadmin_users.id
 */
class TenantCustomPage extends Model
{
    /** Pin to the central connection, same as SuperadminUser. */
    protected $connection = 'central';

    protected $table = 'tenant_custom_pages';

    protected $fillable = [
        'tenant_id',
        'title',
        'slug',
        'body',
        'is_published',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
    ];

    /**
     * Published pages belonging to the given tenant.
     */
    public function scopePublishedFor(Builder $query, string $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId)->where('is_published', true);
    }

    /**
     * Fetch a published page by tenant + slug, or null (draft/missing/foreign
     * tenant all resolve to null — the public 404 contract).
     */
    public static function findPublished(string $tenantId, string $slug): ?self
    {
        return static::query()
            ->publishedFor($tenantId)
            ->where('slug', $slug)
            ->first();
    }
}
```

- [ ] **Step 5: Run the test to verify it passes**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add database/migrations/2026_06_12_100000_create_tenant_custom_pages_table.php app/Models/TenantCustomPage.php tests/Feature/Superadmin/TenantCustomPagesTest.php
git commit -m "feat(custom-pages): central tenant_custom_pages table + model"
```

---

### Task 2: Public controller, route, and view

**Files:**
- Create: `app/Http/Controllers/Web/TenantCustomPageController.php`
- Create: `resources/views/public/custom-page.blade.php`
- Modify: `routes/tenant-web.php` (after the legal-docs routes, ~line 126)
- Test: `tests/Feature/Superadmin/TenantCustomPagesTest.php` (extend)

Tenant HTTP routes 404 in the local test harness (no per-tenant routing), so — exactly like `TenantLegalDocsTest` — the tests invoke the controller directly inside an initialized tenant context.

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/Superadmin/TenantCustomPagesTest.php` (inside the class) and add these imports at the top of the file:

```php
use App\Http\Controllers\Web\TenantCustomPageController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
```

```php
    // -- Public rendering (/pages/{slug}) ------------------------------------

    public function test_public_show_renders_published_page_for_current_tenant(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History',
            'slug' => 'our-history',
            'body' => '<h2>Roots</h2><p>Distinctive history body 77.</p>',
            'is_published' => true,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $html = (new TenantCustomPageController)->show('our-history')->render();

            $this->assertStringContainsString('Our History', $html);
            $this->assertStringContainsString('Distinctive history body 77.', $html);
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_show_404s_for_draft_pages(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Draft', 'slug' => 'draft-page',
            'body' => '<p>Not yet.</p>', 'is_published' => false,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $this->expectException(NotFoundHttpException::class);
            (new TenantCustomPageController)->show('draft-page');
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_show_404s_for_unknown_slug(): void
    {
        try {
            tenancy()->initialize($this->tenant);

            $this->expectException(NotFoundHttpException::class);
            (new TenantCustomPageController)->show('never-created');
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_show_is_scoped_to_the_current_tenant(): void
    {
        // Author a page for pagesco, then render under a different tenant —
        // the other tenant must 404, not leak pagesco's page.
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Secret', 'slug' => 'secret-page',
            'body' => '<p>Secret pagesco body.</p>', 'is_published' => true,
        ]);

        $other = $this->createTestTenant('otherco2');

        try {
            tenancy()->initialize($other);

            $this->expectException(NotFoundHttpException::class);
            (new TenantCustomPageController)->show('secret-page');
        } finally {
            tenancy()->end();
        }
    }
```

- [ ] **Step 2: Run to verify they fail**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: the 4 new tests FAIL — `Class "App\Http\Controllers\Web\TenantCustomPageController" not found`. The 2 Task-1 tests still pass.

- [ ] **Step 3: Create the controller**

Create `app/Http/Controllers/Web/TenantCustomPageController.php`:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\TenantCustomPage;
use Illuminate\Contracts\View\View;
use Mews\Purifier\Facades\Purifier;

/**
 * Renders a tenant's superadmin-authored custom pages at /pages/{slug}.
 *
 * Unlike TenantLegalController (which always returns 200 with a placeholder
 * for the Play Store console), custom pages 404 when missing, unpublished, or
 * belonging to another tenant — drafts must never be publicly reachable.
 */
class TenantCustomPageController extends Controller
{
    public function show(string $slug): View
    {
        $tenantId = (string) tenant('id');
        abort_if($tenantId === '', 404);

        $page = TenantCustomPage::findPublished($tenantId, $slug);
        abort_if($page === null, 404);

        // Body is pre-sanitized on save; re-clean on render as defense in depth
        // (the column could be touched out-of-band, and double-cleaning is
        // cheap and idempotent for already-safe HTML).
        $body = ($page->body !== null && trim($page->body) !== '')
            ? Purifier::clean($page->body, 'richtext')
            : null;

        return view('public.custom-page', [
            'title' => $page->title,
            'body' => $body,
        ]);
    }
}
```

- [ ] **Step 4: Create the public view**

Create `resources/views/public/custom-page.blade.php` (mirrors `public/legal-document.blade.php`):

```blade
@extends('layouts.public')

@section('title', $title)

@section('content')
    <section class="bg-surface px-4 py-12 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-3xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $title }}</h1>

            @if ($body)
                {{-- $body is sanitized HTML (Purifier richtext profile). --}}
                <div class="prose prose-neutral mt-8 max-w-none leading-relaxed text-text-muted">
                    {!! $body !!}
                </div>
            @endif
        </div>
    </section>
@endsection
```

- [ ] **Step 5: Register the route**

In `routes/tenant-web.php`, directly AFTER the existing legal-docs routes (the `public.legal.terms-and-conditions` route, ~line 126), add:

```php
// Superadmin-authored per-tenant custom pages (central tenant_custom_pages
// table). Lives under the dedicated /pages/ prefix so slugs can never collide
// with other public first-segment paths. Draft pages 404.
Route::get('/pages/{slug}', [\App\Http\Controllers\Web\TenantCustomPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('public.custom-page');
```

(Use the FQCN inline as shown, or add a `use` import at the top matching the file's existing style — check how `TenantLegalController` is referenced and match it.)

- [ ] **Step 6: Run the tests to verify they pass**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: PASS (6 tests).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Http/Controllers/Web/TenantCustomPageController.php resources/views/public/custom-page.blade.php routes/tenant-web.php tests/Feature/Superadmin/TenantCustomPagesTest.php
git commit -m "feat(custom-pages): public /pages/{slug} route + controller + view"
```

---

### Task 3: TenantDetail Pages tab — backend (Livewire CRUD)

**Files:**
- Modify: `app/Livewire/Superadmin/Tenants/TenantDetail.php`
- Test: `tests/Feature/Superadmin/TenantCustomPagesTest.php` (extend)

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/Superadmin/TenantCustomPagesTest.php`. Add imports:

```php
use App\Livewire\Superadmin\Tenants\TenantDetail;
use Livewire\Livewire;
```

```php
    // -- Superadmin Pages tab CRUD -------------------------------------------

    public function test_create_page_persists_sanitized_body_and_auto_slug(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'Our Great History')
            ->set('pageBody', '<h2>Roots</h2><p>Body.</p><script>alert(1)</script>')
            ->set('pageIsPublished', true)
            ->call('savePage')
            ->assertHasNoErrors();

        $page = TenantCustomPage::query()
            ->where('tenant_id', $this->tenant->getKey())
            ->where('slug', 'our-great-history') // auto-slugged from title
            ->first();

        $this->assertNotNull($page);
        $this->assertTrue($page->is_published);
        $this->assertStringNotContainsString('<script', (string) $page->body);
        $this->assertStringNotContainsString('alert(1)', (string) $page->body);
        $this->assertStringContainsString('Roots', (string) $page->body);
    }

    public function test_manual_slug_edit_stops_auto_follow_and_is_used(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'First Title')
            ->set('pageSlug', 'my-custom-slug')   // operator overrides
            ->set('pageTitle', 'Second Title')    // later title edit must NOT clobber
            ->call('savePage')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tenant_custom_pages', [
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Second Title',
            'slug' => 'my-custom-slug',
        ], 'central');
    }

    public function test_save_rejects_duplicate_slug_for_same_tenant(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Existing', 'slug' => 'taken', 'is_published' => true,
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'Another')
            ->set('pageSlug', 'taken')
            ->call('savePage')
            ->assertHasErrors(['pageSlug']);
    }

    public function test_save_rejects_invalid_slug_format(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'Whatever')
            ->set('pageSlug', 'Bad Slug!!')
            ->call('savePage')
            ->assertHasErrors(['pageSlug']);
    }

    public function test_edit_updates_existing_page_keeping_same_row(): void
    {
        $page = TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Old Title', 'slug' => 'old-title',
            'body' => '<p>Old body.</p>', 'is_published' => false,
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('editPage', $page->id)
            ->assertSet('pageTitle', 'Old Title')
            ->assertSet('pageSlug', 'old-title')
            ->set('pageTitle', 'New Title')
            ->set('pageIsPublished', true)
            ->call('savePage')
            ->assertHasNoErrors();

        $this->assertSame(1, TenantCustomPage::query()->where('tenant_id', $this->tenant->getKey())->count());

        $page->refresh();
        $this->assertSame('New Title', $page->title);
        $this->assertSame('old-title', $page->slug); // editing an existing page never auto-reslugs
        $this->assertTrue($page->is_published);
    }

    public function test_edit_page_is_scoped_to_the_tenant(): void
    {
        $other = $this->createTestTenant('otherco3');
        $foreign = TenantCustomPage::create([
            'tenant_id' => $other->getKey(),
            'title' => 'Foreign', 'slug' => 'foreign', 'is_published' => true,
        ]);

        // Editing another tenant's page id from this tenant's detail screen
        // must not hydrate the form (no cross-tenant access by id).
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('editPage', $foreign->id)
            ->assertSet('pageFormOpen', false);
    }

    public function test_delete_page_removes_row_scoped_to_tenant(): void
    {
        $mine = TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Mine', 'slug' => 'mine', 'is_published' => true,
        ]);
        $other = $this->createTestTenant('otherco4');
        $foreign = TenantCustomPage::create([
            'tenant_id' => $other->getKey(),
            'title' => 'Foreign', 'slug' => 'foreign2', 'is_published' => true,
        ]);

        $component = Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('deletePage', $mine->id);

        $this->assertDatabaseMissing('tenant_custom_pages', ['id' => $mine->id], 'central');

        // Foreign id: silently no-op, row survives.
        $component->call('deletePage', $foreign->id);
        $this->assertDatabaseHas('tenant_custom_pages', ['id' => $foreign->id], 'central');
    }

    public function test_pages_tab_lists_the_tenants_pages(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Listed Page', 'slug' => 'listed-page', 'is_published' => true,
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->assertSee('Listed Page')
            ->assertSee('/pages/listed-page');
    }

    public function test_save_rejects_oversize_body(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'Big')
            ->set('pageBody', str_repeat('a', TenantDetail::PAGE_BODY_MAX + 1))
            ->call('savePage')
            ->assertHasErrors(['pageBody']);
    }
```

- [ ] **Step 2: Run to verify they fail**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: new tests FAIL (`newPage` method not found / property errors). Note: `test_pages_tab_lists_the_tenants_pages` also needs the Task 4 Blade to pass `assertSee` — it is EXPECTED to keep failing until Task 4. All others must pass by the end of this task.

- [ ] **Step 3: Implement the Pages tab backend in TenantDetail**

In `app/Livewire/Superadmin/Tenants/TenantDetail.php`:

(a) Add imports at the top if missing:

```php
use App\Models\TenantCustomPage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
```

(b) Add state properties after the Legal tab state block (~line 121, after `$legalLoaded`):

```php
    // Pages tab state — superadmin-authored custom pages (central DB).
    // Same storage pattern as the Legal tab: no $tenant->run() needed.

    /** @var array<int, array<string, mixed>> Rows for the list view. */
    public array $pagesList = [];

    /** True once the Pages tab has hydrated the list from the central table. */
    public bool $pagesLoaded = false;

    /** Whether the create/edit pane is open. */
    public bool $pageFormOpen = false;

    /** Row id being edited; null while creating a new page. */
    public ?int $pageEditingId = null;

    public string $pageTitle = '';

    public string $pageSlug = '';

    /**
     * Once the operator edits the slug by hand (or an existing page is opened),
     * title edits stop auto-filling the slug.
     */
    public bool $pageSlugTouched = false;

    public bool $pageIsPublished = false;

    /** English-only HTML, sanitized on save (Purifier richtext profile). */
    public string $pageBody = '';
```

(c) Add the max-length constant next to `LEGAL_BODY_MAX`:

```php
    /** Max stored page body (~200KB) — same ceiling as legal documents. */
    public const PAGE_BODY_MAX = 200000;
```

(d) Wire the tab into the existing lifecycle. In `mount()`, after the existing `if ($this->activeTab === 'legal')` block, add:

```php
        // Eagerly hydrate the Pages tab when deep-linking to ?tab=pages
        if ($this->activeTab === 'pages') {
            $this->loadPagesTab();
        }
```

In `switchTab()`, after the `if ($tab === 'legal')` block, add:

```php
        if ($tab === 'pages') {
            $this->loadPagesTab();
        }
```

(e) Add the tab methods after the Legal-tab method block (after `getLegalLinksProperty()` and its helpers — keep the file's section-comment style):

```php
    // -----------------------------------------------------------------------
    // Pages tab — superadmin-authored per-tenant custom pages (central DB)
    // -----------------------------------------------------------------------

    /**
     * Hydrate the page list from the central tenant_custom_pages table.
     */
    public function loadPagesTab(): void
    {
        $host = \App\Support\Legal\LegalDocumentLink::canonicalHost($this->tenant);

        $this->pagesList = TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->orderBy('title')
            ->get(['id', 'title', 'slug', 'is_published', 'updated_at'])
            ->map(fn (TenantCustomPage $p): array => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'is_published' => $p->is_published,
                'updated_at' => $p->updated_at?->format('M d, Y H:i'),
                'url' => $host ? 'https://'.$host.'/pages/'.$p->slug : null,
            ])
            ->all();

        $this->pagesLoaded = true;
    }

    /** Open the form pane in create mode. */
    public function newPage(): void
    {
        $this->resetPageForm();
        $this->pageFormOpen = true;
    }

    /** Open the form pane for an existing page (scoped to this tenant). */
    public function editPage(int $id): void
    {
        $page = TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->find($id);

        if ($page === null) {
            return; // foreign/unknown id — never hydrate cross-tenant rows
        }

        $this->resetPageForm();
        $this->pageEditingId = $page->id;
        $this->pageTitle = $page->title;
        $this->pageSlug = $page->slug;
        $this->pageSlugTouched = true; // existing slugs never auto-follow title edits
        $this->pageIsPublished = $page->is_published;
        $this->pageBody = (string) $page->body;
        $this->pageFormOpen = true;
    }

    /** Close the form pane, discarding unsaved edits. */
    public function cancelPageForm(): void
    {
        $this->resetPageForm();
    }

    /**
     * Auto-fill the slug from the title until the operator touches the slug.
     * (Livewire updated-hooks fire only on client round-trips, so the
     * programmatic assignment below does not re-enter updatedPageSlug.)
     */
    public function updatedPageTitle(string $value): void
    {
        if (! $this->pageSlugTouched) {
            $this->pageSlug = Str::slug($value);
        }
    }

    public function updatedPageSlug(): void
    {
        $this->pageSlugTouched = true;
    }

    public function savePage(): void
    {
        $tenantId = (string) $this->tenant->getKey();

        $this->pageSlug = trim($this->pageSlug);

        $this->validate([
            'pageTitle' => ['required', 'string', 'max:150'],
            'pageSlug' => [
                'required', 'string', 'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('central.tenant_custom_pages', 'slug')
                    ->where('tenant_id', $tenantId)
                    ->ignore($this->pageEditingId),
            ],
            'pageBody' => ['nullable', 'string', 'max:'.self::PAGE_BODY_MAX],
        ], [
            'pageSlug.regex' => 'Slug may only contain lowercase letters, numbers and hyphens.',
            'pageSlug.unique' => 'This tenant already has a page with this slug.',
        ]);

        // The richtext Purifier profile strips script/style/iframe/on* and
        // keeps img[src|alt|width|height] — see config/purifier.php.
        $clean = trim($this->pageBody) === ''
            ? null
            : \Mews\Purifier\Facades\Purifier::clean($this->pageBody, 'richtext');

        $attributes = [
            'title' => $this->pageTitle,
            'slug' => $this->pageSlug,
            'body' => $clean,
            'is_published' => $this->pageIsPublished,
            'updated_by' => auth('superadmin')->id(),
        ];

        if ($this->pageEditingId !== null) {
            TenantCustomPage::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $this->pageEditingId)
                ->firstOrFail()
                ->update($attributes);
        } else {
            $created = TenantCustomPage::create(['tenant_id' => $tenantId] + $attributes);
            $this->pageEditingId = $created->id; // stay in edit mode on the new row
        }

        // Reflect the sanitized result back into the editor-bound property so
        // the operator sees exactly what was stored (e.g. stripped markup).
        $this->pageBody = (string) $clean;
        $this->pageSlugTouched = true;

        $this->loadPagesTab();
        session()->flash('message', 'Page saved.');
    }

    public function deletePage(int $id): void
    {
        TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->where('id', $id)
            ->delete();

        if ($this->pageEditingId === $id) {
            $this->resetPageForm();
        }

        $this->loadPagesTab();
        session()->flash('message', 'Page deleted.');
    }

    private function resetPageForm(): void
    {
        $this->pageFormOpen = false;
        $this->pageEditingId = null;
        $this->pageTitle = '';
        $this->pageSlug = '';
        $this->pageSlugTouched = false;
        $this->pageIsPublished = false;
        $this->pageBody = '';
    }
```

- [ ] **Step 4: Run the tests**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: ALL pass EXCEPT `test_pages_tab_lists_the_tenants_pages` (needs the Task 4 Blade to render the list — `assertSee` fails until then). If anything else fails, fix it now.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Livewire/Superadmin/Tenants/TenantDetail.php tests/Feature/Superadmin/TenantCustomPagesTest.php
git commit -m "feat(custom-pages): Pages tab CRUD backend in superadmin TenantDetail"
```

---

### Task 4: Pages tab — Blade UI

**Files:**
- Modify: `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`
  - Tab nav array (~line 73)
  - New `pages` section after the `legal` section (after its `@endif`, ~line 999)

Design constraints (per repo conventions): superadmin dark panel style (`border-gray-800 bg-gray-900`, like the Legal tab), phosphor icons, no `dark:` variants. The Trix `@assets` block self-dedupes, so the pages section carries its own copy.

- [ ] **Step 1: Register the tab in the nav**

In the tab array at ~line 73, add `'pages' => 'Pages'` immediately after `'legal' => 'Legal'`:

```blade
@foreach (['overview' => 'Overview', 'subscription' => 'Subscription', 'modules' => 'Modules', 'mobile-ui' => 'Mobile UI', 'theme' => 'Theme', 'menu' => 'Menu', 'domains' => 'Domains', 'secrets' => 'Secrets', 'exports' => 'Exports', 'settings' => 'Settings', 'legal' => 'Legal', 'pages' => 'Pages', 'member-types' => 'Member Types'] as $tab => $label)
```

(If the array on main has drifted, just insert `'pages' => 'Pages'` after `'legal' => 'Legal'` in whatever the current array is.)

- [ ] **Step 2: Add the Pages tab section**

After the closing `@endif` of the `@if ($activeTab === 'legal')` section (~line 999), add:

```blade
    @if ($activeTab === 'pages')
        <div class="space-y-6 legal-trix-scope">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Custom Pages</h3>
                        <p class="text-xs text-gray-500">
                            Author rich-text pages for this tenant. Published pages render publicly at
                            <code class="rounded bg-gray-800 px-1 py-0.5 font-mono text-[11px] text-gray-300">/pages/&lcub;slug&rcub;</code>
                            on the tenant's domain and can be added to the tenant's navigation from their menu builder.
                        </p>
                    </div>
                    <button wire:click="newPage"
                        class="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-plus text-base"></i> New Page
                    </button>
                </div>
            </div>

            {{-- Page list --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                @if (count($pagesList) === 0)
                    <p class="text-sm text-gray-500">No custom pages yet. Create the first one with “New Page”.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-800 text-xs uppercase tracking-wide text-gray-500">
                                    <th class="py-2 pr-4 font-semibold">Title</th>
                                    <th class="py-2 pr-4 font-semibold">URL</th>
                                    <th class="py-2 pr-4 font-semibold">Status</th>
                                    <th class="py-2 pr-4 font-semibold">Updated</th>
                                    <th class="py-2 font-semibold"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pagesList as $page)
                                    <tr class="border-b border-gray-800/60" wire:key="page-row-{{ $page['id'] }}">
                                        <td class="py-3 pr-4 font-medium text-gray-200">{{ $page['title'] }}</td>
                                        <td class="py-3 pr-4">
                                            @if ($page['url'])
                                                <a href="{{ $page['url'] }}" target="_blank" rel="noopener noreferrer"
                                                    class="font-mono text-xs text-brand-primary underline-offset-2 hover:underline">/pages/{{ $page['slug'] }}</a>
                                            @else
                                                <span class="font-mono text-xs text-gray-400">/pages/{{ $page['slug'] }}</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4">
                                            @if ($page['is_published'])
                                                <span class="rounded bg-emerald-900/40 px-2 py-0.5 text-xs font-medium text-status-success">Published</span>
                                            @else
                                                <span class="rounded bg-gray-800 px-2 py-0.5 text-xs font-medium text-gray-400">Draft</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4 text-xs text-gray-500">{{ $page['updated_at'] }}</td>
                                        <td class="py-3 text-right">
                                            <button wire:click="editPage({{ $page['id'] }})"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 px-3 py-1.5 text-xs font-medium text-gray-300 transition hover:bg-gray-800">
                                                <i class="ph ph-pencil-simple text-sm"></i> Edit
                                            </button>
                                            <button wire:click="deletePage({{ $page['id'] }})"
                                                wire:confirm="Delete the page “{{ $page['title'] }}”? This cannot be undone."
                                                class="ml-1 inline-flex items-center gap-1.5 rounded-lg border border-red-900 px-3 py-1.5 text-xs font-medium text-status-danger transition hover:bg-red-900/30">
                                                <i class="ph ph-trash text-sm"></i> Delete
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Create / edit pane --}}
            @if ($pageFormOpen)
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">
                        {{ $pageEditingId ? 'Edit Page' : 'New Page' }}
                    </h3>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">Title</label>
                            <input type="text" wire:model.live.debounce.400ms="pageTitle"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            @error('pageTitle') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">Slug</label>
                            <div class="flex items-center gap-2">
                                <span class="shrink-0 font-mono text-xs text-gray-500">/pages/</span>
                                <input type="text" wire:model.live.debounce.400ms="pageSlug"
                                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            </div>
                            @error('pageSlug') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <label class="mt-4 inline-flex cursor-pointer items-center gap-2">
                        <input type="checkbox" wire:model.live="pageIsPublished"
                            class="h-4 w-4 rounded border-gray-700 bg-gray-800 text-brand-primary focus:ring-brand-primary">
                        <span class="text-sm text-gray-300">Published</span>
                        <span class="text-xs text-gray-500">(drafts return 404 publicly)</span>
                    </label>

                    <div class="mt-4">
                        <label class="mb-1 block text-xs font-medium text-gray-400">Body</label>
                        <x-superadmin.trix-editor
                            field="pageBody"
                            :value="$pageBody"
                            editor-id="custom-page-editor-{{ $pageEditingId ?? 'new' }}"
                            :upload-url="route('superadmin.tenants.pages.uploads', $tenant)" />
                    </div>

                    <div class="mt-4 flex justify-end gap-2">
                        <button wire:click="cancelPageForm"
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                            Cancel
                        </button>
                        <button wire:click="savePage"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                            <i class="ph ph-floppy-disk text-base"></i> Save Page
                        </button>
                    </div>
                </div>
            @endif
        </div>

        {{-- Self-hosted Trix (static assets, no Vite). @assets self-dedupes —
             identical to the Legal tab block; see that block's comment for why
             trix-dark.css must be a <link>, not inline <style>. --}}
        @assets
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix.css') }}">
            <link rel="stylesheet" href="{{ asset('vendor/trix/trix-dark.css') }}">
            <script src="{{ asset('vendor/trix/trix.umd.min.js') }}"></script>
        @endassets
    @endif
```

NOTE: the `:upload-url` prop and the `superadmin.tenants.pages.uploads` route do not exist until Task 5. To keep this task green on its own, pass `:upload-url="null"` here in Task 4 and flip it to `route('superadmin.tenants.pages.uploads', $tenant)` in Task 5 Step 6 — unknown props on a Blade component would land in `$attributes` silently, but the route() call would throw. USE `:upload-url="null"` IN THIS TASK.

- [ ] **Step 3: Run the full feature test (incl. the deferred list test)**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: ALL tests pass now, including `test_pages_tab_lists_the_tenants_pages`.

- [ ] **Step 4: Quick render sanity for other tabs (no regression)**

```bash
php artisan test --filter=TenantLegalDocsTest
```

Expected: PASS — the Legal tab is untouched.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add resources/views/livewire/superadmin/tenants/tenant-detail.blade.php
git commit -m "feat(custom-pages): Pages tab UI (list + create/edit pane with Trix)"
```

---

### Task 5: Image uploads — endpoint + Trix attachment support

**Files:**
- Create: `app/Http/Controllers/Superadmin/TenantPageUploadController.php`
- Modify: `routes/superadmin.php` (inside the `Route::middleware('superadmin')` group, near the other `/tenants/{tenant}` routes ~line 60-75)
- Modify: `resources/views/components/superadmin/trix-editor.blade.php`
- Modify: `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` (flip `:upload-url`)
- Test: `tests/Feature/Superadmin/TenantCustomPagesTest.php` (extend)

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/Superadmin/TenantCustomPagesTest.php`. Add imports:

```php
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
```

```php
    // -- Image upload endpoint ------------------------------------------------

    public function test_upload_stores_image_and_returns_host_relative_url(): void
    {
        Storage::fake('public');

        $response = $this->post(
            route('superadmin.tenants.pages.uploads', $this->tenant),
            ['file' => UploadedFile::fake()->image('photo.jpg', 800, 600)],
        );

        $response->assertOk()->assertJsonStructure(['url']);

        $url = $response->json('url');
        $this->assertStringStartsWith('/storage/custom-pages/'.$this->tenant->getKey().'/', $url);

        $relative = str_replace('/storage/', '', $url);
        Storage::disk('public')->assertExists($relative);
    }

    public function test_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');

        $this->post(
            route('superadmin.tenants.pages.uploads', $this->tenant),
            ['file' => UploadedFile::fake()->create('evil.php', 10, 'text/php')],
        )->assertSessionHasErrors(['file']);
    }

    public function test_upload_rejects_oversize_images(): void
    {
        Storage::fake('public');

        $this->post(
            route('superadmin.tenants.pages.uploads', $this->tenant),
            ['file' => UploadedFile::fake()->image('huge.jpg')->size(6000)], // 6MB > 5MB cap
        )->assertSessionHasErrors(['file']);
    }

    public function test_upload_requires_superadmin_auth(): void
    {
        auth('superadmin')->logout();

        $this->post(
            route('superadmin.tenants.pages.uploads', $this->tenant),
            ['file' => UploadedFile::fake()->image('photo.jpg')],
        )->assertRedirect(); // guest → redirected to superadmin login
    }
```

- [ ] **Step 2: Run to verify they fail**

```bash
php artisan test --filter=TenantCustomPagesTest
```

Expected: the 4 new tests FAIL — `Route [superadmin.tenants.pages.uploads] not defined`.

- [ ] **Step 3: Create the upload controller**

Create `app/Http/Controllers/Superadmin/TenantPageUploadController.php`:

```php
<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives Trix image attachments for the superadmin Custom Pages editor and
 * stores them on the public disk under custom-pages/{tenant_id}/.
 *
 * The returned URL is HOST-RELATIVE (/storage/...) on purpose: the image is
 * embedded in a page that renders on the TENANT's domain while the editor runs
 * on the central superadmin domain — a relative URL resolves correctly on
 * both, since every host is served by the same app container and shared
 * storage volume.
 *
 * Images are public by design: they only ever appear inside pages that are
 * themselves public. Orphans (uploaded, then the page never saved) are
 * accepted as-is — the standard Trix trade-off.
 */
class TenantPageUploadController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ]);

        $path = $request->file('file')->store('custom-pages/'.$tenant->getKey(), 'public');

        return response()->json(['url' => '/storage/'.$path]);
    }
}
```

- [ ] **Step 4: Register the route**

In `routes/superadmin.php`, inside the `Route::middleware('superadmin')->group(...)`, after the tenant impersonation routes (~line 67), add:

```php
    // Trix image uploads for the per-tenant Custom Pages editor.
    Route::post('/tenants/{tenant}/pages/uploads', \App\Http\Controllers\Superadmin\TenantPageUploadController::class)
        ->name('superadmin.tenants.pages.uploads');
```

(Match the file's import style — if other controllers are imported with `use` at the top, do the same.)

- [ ] **Step 5: Add attachment support to the Trix editor component**

Replace the full contents of `resources/views/components/superadmin/trix-editor.blade.php` with:

```blade
@props([
    'field',        // Livewire property name to bind (e.g. "legalPrivacyBody")
    'value' => '',  // current HTML body (server-rendered initial state)
    'editorId',     // unique id pairing <trix-editor> with its hidden <input>
    'uploadUrl' => null, // POST endpoint for image attachments; null = attachments rejected
])

{{--
    Livewire-safe Trix editor.

    - The <trix-editor> + its paired hidden <input> live inside a wire:ignore
      container so Livewire re-renders never wipe the editor DOM.
    - An Alpine wrapper entangles the Livewire property. On init it seeds the
      editor with the persisted HTML; on every `trix-change` it writes the
      editor's HTML back into the entangled property (which Trix also mirrors
      into the paired hidden input).
    - A $watch on the entangled value re-loads the editor ONLY when the server
      pushes a different value (e.g. the save handler stored a sanitized body),
      guarding against feedback loops by comparing against current editor HTML.
    - Attachments: without uploadUrl every file drop is rejected (prevents Trix
      embedding base64 blobs that the sanitizer would store verbatim). With
      uploadUrl, images ≤5MB upload via fetch and the attachment URL is swapped
      to the stored /storage/... path; failures remove the attachment.
    - Degrades to a plain <textarea> bound with wire:model when JS is disabled.
--}}
<div
    x-data="{
        body: @entangle($field).live,
        syncing: false,
        uploadUrl: @js($uploadUrl),
        csrf: @js(csrf_token()),
        init() {
            const editor = this.$refs.editor;
            const input = this.$refs.input;

            // Seed the editor with the server-provided initial value.
            if (editor && editor.editor && input.value) {
                editor.editor.loadHTML(input.value);
            }

            editor.addEventListener('trix-change', () => {
                if (this.syncing) return;
                this.body = input.value;
            });

            // When the server pushes a changed value, reflect it into the editor
            // without bouncing it straight back through trix-change.
            this.$watch('body', (val) => {
                const current = input.value;
                if ((val ?? '') === current) return;
                this.syncing = true;
                editor.editor.loadHTML(val ?? '');
                this.$nextTick(() => { this.syncing = false; });
            });

            editor.addEventListener('trix-file-accept', (e) => {
                if (!this.uploadUrl) { e.preventDefault(); return; }
                const ok = e.file
                    && ['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(e.file.type)
                    && e.file.size <= 5 * 1024 * 1024;
                if (!ok) e.preventDefault();
            });

            editor.addEventListener('trix-attachment-add', (e) => {
                const attachment = e.attachment;
                if (!this.uploadUrl || !attachment.file) return;

                const data = new FormData();
                data.append('file', attachment.file);

                fetch(this.uploadUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' },
                    body: data,
                })
                    .then((r) => { if (!r.ok) throw new Error('upload failed'); return r.json(); })
                    .then(({ url }) => {
                        attachment.setUploadProgress(100);
                        attachment.setAttributes({ url: url, href: url });
                    })
                    .catch(() => attachment.remove());
            });
        },
    }"
>
    <noscript>
        <textarea wire:model="{{ $field }}" rows="12"
            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">{{ $value }}</textarea>
    </noscript>

    <div wire:ignore>
        <input id="{{ $editorId }}" type="hidden" x-ref="input" value="{{ $value }}">
        <trix-editor input="{{ $editorId }}" x-ref="editor"></trix-editor>
    </div>

    @error($field)
        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
    @enderror
</div>
```

(The only changes vs. the existing file: the `uploadUrl` prop, `uploadUrl`/`csrf` Alpine state, and the two new event listeners. The Legal tab passes no `upload-url`, so its editors now actively reject file drops — a hardening, since previously dropped files would embed as base64.)

- [ ] **Step 6: Flip the Pages tab editor to the real upload URL**

In `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php`, in the Pages form pane, change:

```blade
                            :upload-url="null" />
```

to:

```blade
                            :upload-url="route('superadmin.tenants.pages.uploads', $tenant)" />
```

- [ ] **Step 7: Run the tests**

```bash
php artisan test --filter=TenantCustomPagesTest && php artisan test --filter=TenantLegalDocsTest
```

Expected: ALL pass.

- [ ] **Step 8: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Http/Controllers/Superadmin/TenantPageUploadController.php routes/superadmin.php resources/views/components/superadmin/trix-editor.blade.php resources/views/livewire/superadmin/tenants/tenant-detail.blade.php tests/Feature/Superadmin/TenantCustomPagesTest.php
git commit -m "feat(custom-pages): Trix image attachments via superadmin upload endpoint"
```

---

### Task 6: Menu-builder integration (`custom:{slug}` page keys)

**Files:**
- Modify: `app/Support/Cms/MenuTree.php` (add custom-page lookups + per-request memo)
- Modify: `app/Support/Cms/NavLinkResolver.php` (`resolvePageNode`, ~line 91)
- Modify: `app/Livewire/Admin/Cms/MenuBuilder.php` (~line 150 `addPage` validation and ~line 1002 `render`)
- Create: `tests/Feature/Cms/CustomPageMenuTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/Cms/CustomPageMenuTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Models\Tenant;
use App\Models\TenantCustomPage;
use App\Support\Cms\MenuTree;
use App\Support\Cms\NavLinkResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Custom pages join the tenant menu system as `custom:{slug}` page keys:
 * published pages appear in the menu-builder picker and resolve to
 * /pages/{slug} navbar links; unpublished/deleted pages silently drop their
 * link (no broken navbar entries, menu config untouched).
 */
class CustomPageMenuTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('menupagesco');

        // The published-slug memo is static (per-request cache); flush between
        // tests since the test process outlives many "requests".
        MenuTree::flushCustomPageMemo();
    }

    protected function tearDown(): void
    {
        MenuTree::flushCustomPageMemo();
        parent::tearDown();
    }

    private function makeCustomPageNode(string $slug): array
    {
        return [
            'id' => 'page.custom:'.$slug,
            'type' => 'page',
            'label_en' => 'Our History',
            'label_ne' => 'Our History',
            'placement' => 'navbar',
            'visible' => true,
            'page_key' => 'custom:'.$slug,
            'module' => null,
        ];
    }

    public function test_published_pages_appear_in_the_picker_list(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => true,
        ]);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Draft Page', 'slug' => 'draft-page', 'is_published' => false,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $entries = MenuTree::customPagesForCurrentTenant();

            $this->assertSame([
                [
                    'page_key' => 'custom:our-history',
                    'label_en' => 'Our History',
                    'label_ne' => 'Our History',
                    'module' => null,
                ],
            ], $entries);
        } finally {
            tenancy()->end();
        }
    }

    public function test_picker_list_is_empty_outside_tenant_context(): void
    {
        $this->assertSame([], MenuTree::customPagesForCurrentTenant());
    }

    public function test_custom_node_resolves_to_pages_url(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => true,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('our-history')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertCount(1, $links);
            $this->assertSame('Our History', $links[0]['label']);
            $this->assertStringEndsWith('/pages/our-history', $links[0]['href']);
        } finally {
            tenancy()->end();
        }
    }

    public function test_unpublished_page_drops_its_navbar_link(): void
    {
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Our History', 'slug' => 'our-history', 'is_published' => false,
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('our-history')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertSame([], $links);
        } finally {
            tenancy()->end();
        }
    }

    public function test_deleted_page_drops_its_navbar_link(): void
    {
        // Menu node references a slug that no longer exists at all.
        try {
            tenancy()->initialize($this->tenant);

            $links = NavLinkResolver::fromNodes(
                [$this->makeCustomPageNode('vanished')],
                'en',
                ['cms_pages' => true],
            );

            $this->assertSame([], $links);
        } finally {
            tenancy()->end();
        }
    }

    public function test_static_known_pages_are_unaffected(): void
    {
        $keys = array_column(MenuTree::knownPages(), 'page_key');

        $this->assertContains('home', $keys);
        $this->assertContains('contact', $keys);
        $this->assertNotContains('custom:our-history', $keys); // static list stays static
    }
}
```

(`NavLinkResolver::fromNodes(array $nodes, string $locale, array $modules)` — signature verified against `app/Support/Cms/NavLinkResolver.php:48`; the test calls above match it.)

- [ ] **Step 2: Run to verify they fail**

```bash
php artisan test --filter=CustomPageMenuTest
```

Expected: FAIL — `Call to undefined method ...MenuTree::flushCustomPageMemo()`.

- [ ] **Step 3: Extend MenuTree**

In `app/Support/Cms/MenuTree.php`, add inside the class (after `knownPages()`, ~line 188):

```php
    // -----------------------------------------------------------------------
    // Custom pages (superadmin-authored, central tenant_custom_pages table)
    // -----------------------------------------------------------------------

    /**
     * Per-request memo of the current tenant's published custom pages
     * (slug => title). Navbar + footer + the menu-builder picker all consult
     * this in one request; memoizing keeps it to a single central-DB query.
     *
     * @var array<string, string>|null
     */
    private static ?array $customPagesMemo = null;

    /**
     * The current tenant's published custom pages as picker entries, shaped
     * exactly like knownPages() rows so the menu-builder can concatenate them.
     * Empty outside tenant context (e.g. central-domain requests).
     *
     * @return array<int, array{page_key: string, label_en: string, label_ne: string, module: string|null}>
     */
    public static function customPagesForCurrentTenant(): array
    {
        $entries = [];

        foreach (self::publishedCustomPages() as $slug => $title) {
            $entries[] = [
                'page_key' => 'custom:'.$slug,
                'label_en' => $title,
                'label_ne' => $title, // no translation source — superadmin authors English-only
                'module' => null,
            ];
        }

        return $entries;
    }

    /**
     * Whether a `custom:{slug}` page is currently published for this tenant —
     * used by NavLinkResolver so stale menu nodes silently drop their link.
     */
    public static function customPageIsPublished(string $slug): bool
    {
        return array_key_exists($slug, self::publishedCustomPages());
    }

    /** Reset the memo (tests; the static survives across simulated requests). */
    public static function flushCustomPageMemo(): void
    {
        self::$customPagesMemo = null;
    }

    /**
     * @return array<string, string> slug => title
     */
    private static function publishedCustomPages(): array
    {
        if (self::$customPagesMemo !== null) {
            return self::$customPagesMemo;
        }

        if (! function_exists('tenant') || tenant() === null) {
            // Central context: no tenant, no custom pages. NOT memoized so a
            // later tenant-context call in the same process still resolves.
            return [];
        }

        return self::$customPagesMemo = \App\Models\TenantCustomPage::query()
            ->publishedFor((string) tenant('id'))
            ->orderBy('title')
            ->pluck('title', 'slug')
            ->all();
    }
```

- [ ] **Step 4: Teach NavLinkResolver the `custom:` prefix**

In `app/Support/Cms/NavLinkResolver.php`, at the TOP of `resolvePageNode()` (before the `$module` gate, ~line 93), add:

```php
        $pageKey = $node['page_key'] ?? '';

        // Superadmin-authored custom pages: custom:{slug}. Unpublished or
        // deleted pages return null so the navbar silently omits the link —
        // the menu config is never rewritten; republishing restores the link.
        if (str_starts_with($pageKey, 'custom:')) {
            return self::resolveCustomPageNode(substr($pageKey, 7), $label);
        }
```

(The method already starts with `$pageKey = $node['page_key'] ?? '';` — keep one copy of that line, with the custom-prefix branch right after it.)

Then add the private helper after `resolvePageNode()`:

```php
    /**
     * @return array<string, mixed>|null
     */
    private static function resolveCustomPageNode(string $slug, string $label): ?array
    {
        if (! MenuTree::customPageIsPublished($slug)) {
            return null;
        }

        try {
            $href = route('public.custom-page', ['slug' => $slug]);
            $active = request()->routeIs('public.custom-page')
                && request()->route('slug') === $slug;
        } catch (\Exception) {
            return null;
        }

        return ['label' => $label, 'href' => $href, 'active' => $active, 'module' => null];
    }
```

- [ ] **Step 5: Surface custom pages in the MenuBuilder picker**

In `app/Livewire/Admin/Cms/MenuBuilder.php`:

(a) ~line 150 (inside the add-page handler):

```php
        // Find the page in knownPages
        $knownPages = MenuTree::knownPages();
```

becomes:

```php
        // Find the page among the static internal pages + this tenant's
        // published custom pages (custom:{slug} keys).
        $knownPages = array_merge(MenuTree::knownPages(), MenuTree::customPagesForCurrentTenant());
```

(b) ~line 1002 (inside `render()`):

```php
        $knownPages = MenuTree::knownPages();
```

becomes:

```php
        $knownPages = array_merge(MenuTree::knownPages(), MenuTree::customPagesForCurrentTenant());
```

No Blade change needed — `menu-builder.blade.php` already iterates `$knownPages` for the picker `<select>`.

(c) Check the node-id construction in the add-page handler (~line 160): it builds `'id' => 'page.'.$this->addPageKey.'-'.uniqid()`. A `custom:our-history` key yields id `page.custom:our-history-...` — verify nothing downstream chokes on `:` in node ids by running the MenuBuilder test suite (Step 6). If an existing validation rejects `:`, relax it for the `custom:` prefix.

- [ ] **Step 6: Run the tests**

```bash
php artisan test --filter=CustomPageMenuTest && php artisan test --filter=MenuBuilder && php artisan test --filter=MenuTree
```

Expected: CustomPageMenuTest PASSES (6 tests); any existing MenuBuilder/MenuTree suites still pass (if no tests match a filter, PHPUnit reports "No tests executed" — that's fine).

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Support/Cms/MenuTree.php app/Support/Cms/NavLinkResolver.php app/Livewire/Admin/Cms/MenuBuilder.php tests/Feature/Cms/CustomPageMenuTest.php
git commit -m "feat(custom-pages): menu-builder picker + navbar resolution via custom:{slug} keys"
```

---

### Task 7: Full verification + style pass

- [ ] **Step 1: Run the full test suite**

```bash
php artisan test 2>&1 | tail -20
```

Expected: green (some suites are known-flaky locally — if a failure appears in a file this branch did NOT touch, re-run that suite alone to confirm it's pre-existing, and note it rather than chasing it).

- [ ] **Step 2: Pint (style) on the touched files only**

```bash
vendor/bin/pint app/Models/TenantCustomPage.php app/Http/Controllers/Web/TenantCustomPageController.php app/Http/Controllers/Superadmin/TenantPageUploadController.php app/Livewire/Superadmin/Tenants/TenantDetail.php app/Support/Cms/MenuTree.php app/Support/Cms/NavLinkResolver.php app/Livewire/Admin/Cms/MenuBuilder.php tests/Feature/Superadmin/TenantCustomPagesTest.php tests/Feature/Cms/CustomPageMenuTest.php
```

If Pint changed anything, re-run the affected test filters, then commit:

```bash
[ "$(git branch --show-current)" = "feature/tenant-custom-pages" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Models/TenantCustomPage.php app/Http/Controllers/Web/TenantCustomPageController.php app/Http/Controllers/Superadmin/TenantPageUploadController.php app/Livewire/Superadmin/Tenants/TenantDetail.php app/Support/Cms/MenuTree.php app/Support/Cms/NavLinkResolver.php app/Livewire/Admin/Cms/MenuBuilder.php tests/Feature/Superadmin/TenantCustomPagesTest.php tests/Feature/Cms/CustomPageMenuTest.php
git commit -m "style(custom-pages): pint"
```

- [ ] **Step 3: Confirm phpunit.xml is NOT modified in git**

```bash
git status --porcelain
```

Expected: `phpunit.xml` shows as ` M` (modified, unstaged) — leave it that way. Nothing else should be dirty.

- [ ] **Step 4: Report**

Report completion: list commits (`git log --oneline origin/main..HEAD`), test counts, and flag the two follow-ups that are NOT in scope for the executor:
1. Adversarial review pass (orchestrator dispatches it).
2. Real-browser verification of Trix attachments + menu picker + public render (orchestrator drives it; tests cannot cover the JS).

---

## Post-implementation (orchestrator-level, not the executor's job)

1. Adversarial review agent on the full diff (review gate).
2. Real-browser verification: superadmin → tenant detail → Pages tab → create page with an embedded image → verify public `/pages/{slug}` on a tenant domain → tenant-admin menu builder → add the page → verify navbar link; also verify the Legal tab editors still work (component was modified).
3. Merge/deploy gate: PR → user confirmation → merge → ff-sync → deploy. One central migration runs automatically via deploy.sh.
4. Cleanup: delete branch + worktree, drop `lak_custompages_*` test DBs (ask first per removal policy).
