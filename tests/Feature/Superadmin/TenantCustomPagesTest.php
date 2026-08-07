<?php

declare(strict_types=1);

namespace Tests\Feature\Superadmin;

use App\Http\Controllers\Web\TenantCustomPageController;
use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantCustomPage;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
        $this->expectException(QueryException::class);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'C', 'slug' => 'shared-slug', 'is_published' => true,
        ]);
    }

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

    // -- Superadmin Pages tab CRUD -------------------------------------------

    public function test_create_page_persists_sanitized_body_and_auto_slug(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('newPage')
            ->set('pageTitle', 'Our Great History')
            ->assertSet('pageSlug', 'our-great-history') // auto-fill follows the title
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

    public function test_edit_can_save_without_changing_slug(): void
    {
        $page = TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Original', 'slug' => 'original', 'is_published' => false,
        ]);
        TenantCustomPage::create([
            'tenant_id' => $this->tenant->getKey(),
            'title' => 'Other', 'slug' => 'other', 'is_published' => false,
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'pages')
            ->call('editPage', $page->id)
            ->set('pageTitle', 'Updated Title')
            ->call('savePage')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tenant_custom_pages', [
            'id' => $page->id, 'title' => 'Updated Title', 'slug' => 'original',
        ], 'central');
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
}
