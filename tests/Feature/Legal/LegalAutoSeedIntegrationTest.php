<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Admin\Cms\CmsPage;
use App\Models\Plan;
use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Integration coverage for the legal auto-seed effort:
 *   - ProvisionTenantJob seeds both legal docs (name-substituted) under a
 *     `seed_legal_documents` step, and a re-run never clobbers authored content.
 *   - The public footer points at the superadmin /legal/* surface.
 *   - The old CMS /privacy-policy + /terms-and-conditions URLs now 301-redirect
 *     to /legal/*, keeping their route names.
 *   - CmsPage no longer accepts the `terms` tab.
 *
 * NOTE: tenant HTTP routes 404 in the local harness (no per-tenant routing —
 * see TenantLegalDocsTest), so the footer + redirect assertions are made at the
 * route-table / blade-source level rather than via real HTTP requests.
 */
class LegalAutoSeedIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function dropTenantDb(string $tenantId): void
    {
        $prefix = config('tenancy.database.prefix', 'tenant');
        \Illuminate\Support\Facades\DB::statement("DROP DATABASE IF EXISTS `{$prefix}{$tenantId}`");
    }

    private function makeProvisionableTenant(string $id, string $name): Tenant
    {
        $this->dropTenantDb($id);

        if (! Sector::where('key', 'cooperative')->exists()) {
            $this->seed(SectorSeeder::class);
        }
        $sector = Sector::where('key', 'cooperative')->first();

        Plan::firstOrCreate(['slug' => 'trial'], [
            'name' => 'Trial', 'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0, 'currency' => 'NPR',
            'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => $id, 'name' => $name, 'slug' => $id,
            'admin_email' => "admin@{$id}.example", 'admin_name' => 'Admin',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => $id, 'is_primary' => true]);

        return $tenant;
    }

    // -- Provisioning seeds legal docs -----------------------------------------

    public function test_provisioning_seeds_both_legal_documents_name_substituted(): void
    {
        Mail::fake();
        $tenant = $this->makeProvisionableTenant('legalseed1', 'Himalaya Welfare Society');

        (new ProvisionTenantJob($tenant->id, Plan::where('slug', 'trial')->value('id')))->handle();

        // A dedicated provisioning step exists and is recorded after seed_app_data.
        $steps = ProvisioningLog::where('tenant_id', $tenant->id)->orderBy('id')->pluck('step')->all();
        $this->assertContains('seed_legal_documents', $steps);
        $seedAppDataIdx = array_search('seed_app_data', $steps, true);
        $seedLegalIdx = array_search('seed_legal_documents', $steps, true);
        $this->assertGreaterThan($seedAppDataIdx, $seedLegalIdx, 'legal seed must run after seed_app_data');

        foreach (TenantLegalDocument::TYPES as $type) {
            $body = TenantLegalDocument::bodyFor($tenant->getKey(), $type);
            $this->assertNotNull($body);
            $this->assertStringContainsString('Himalaya Welfare Society', (string) $body);
        }

        $this->dropTenantDb('legalseed1');
    }

    public function test_provisioning_does_not_overwrite_an_authored_legal_body(): void
    {
        Mail::fake();
        $tenant = $this->makeProvisionableTenant('legalseed2', 'Preserve Org');

        // Author a privacy body BEFORE provisioning runs the seed step.
        TenantLegalDocument::create([
            'tenant_id' => $tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Pre-authored privacy — must survive provisioning.</p>',
        ]);

        (new ProvisionTenantJob($tenant->id, Plan::where('slug', 'trial')->value('id')))->handle();

        $this->assertSame(
            '<p>Pre-authored privacy — must survive provisioning.</p>',
            TenantLegalDocument::bodyFor($tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY),
        );
        // Terms still gets seeded.
        $this->assertNotNull(TenantLegalDocument::bodyFor($tenant->getKey(), TenantLegalDocument::TYPE_TERMS));

        $this->dropTenantDb('legalseed2');
    }

    // -- Footer points at /legal/* ---------------------------------------------

    public function test_footer_links_to_superadmin_legal_surface(): void
    {
        $blade = (string) file_get_contents(
            base_path('resources/views/components/public/footer.blade.php')
        );

        $this->assertStringContainsString("route('public.legal.privacy-policy')", $blade);
        $this->assertStringContainsString("route('public.legal.terms-and-conditions')", $blade);

        // The footer must no longer reference the old CMS-surface route names.
        $this->assertStringNotContainsString("route('public.privacy')", $blade);
        $this->assertStringNotContainsString("route('public.terms')", $blade);
    }

    // -- Old CMS URLs 301-redirect to /legal/* ---------------------------------

    public function test_privacy_route_name_is_preserved_and_redirects_to_legal(): void
    {
        $this->assertResolvesToLegalRedirect('public.privacy', '/legal/privacy-policy');
    }

    public function test_terms_route_name_is_preserved_and_redirects_to_legal(): void
    {
        $this->assertResolvesToLegalRedirect('public.terms', '/legal/terms-and-conditions');
    }

    private function assertResolvesToLegalRedirect(string $name, string $expectedPath): void
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route name {$name} must still exist.");

        // Invoke the route's closure action and assert it is a 301 redirect to
        // the /legal/* path. (HTTP-level would 404 locally without tenant ctx.)
        $action = $route->getAction('uses');
        $this->assertIsCallable($action, "Route {$name} must be a closure redirect.");

        $response = app()->call($action);
        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertSame(301, $response->getStatusCode());
        $this->assertStringEndsWith($expectedPath, $response->getTargetUrl());
    }

    // -- CmsPage rejects the terms tab -----------------------------------------

    public function test_cms_page_no_longer_accepts_the_terms_tab(): void
    {
        $this->actingAsAdminWithCmsManage();

        Livewire::test(CmsPage::class, ['tab' => 'terms'])
            ->assertOk()
            // Unknown tab → falls back to the default 'home', never 'terms'.
            ->assertSet('tab', 'home');
    }

    public function test_cms_page_switch_tab_ignores_terms(): void
    {
        $this->actingAsAdminWithCmsManage();

        Livewire::test(CmsPage::class)
            ->call('switchTab', 'terms')
            ->assertSet('tab', 'home');
    }

    private function actingAsAdminWithCmsManage(): void
    {
        $admin = \App\Models\AdminUser::factory()->create();
        $permission = \App\Models\Permission::query()->firstOrCreate(
            ['name' => 'cms.home.manage'],
            ['display_name' => 'Cms home manage', 'group' => 'content'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');
    }
}
