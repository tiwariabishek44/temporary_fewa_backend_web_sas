<?php

namespace Tests\Feature\Modules;

use App\Livewire\Admin\AppStoreDetailPage;
use App\Livewire\Admin\AppStorePage;
use App\Models\AdminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * UI-surface enforcement of the `exclude_tenants` DENYLIST for the shared
 * `business_directory` module (manifest `exclude_tenants => ['ncda']`).
 *
 * ExcludeTenantsInstallGuardTest already pins the SERVICE-level refusal
 * (ModuleStateService::guardTenantNotExcluded). This suite closes the review's
 * finding that the denylist was honoured in only SOME of the places a module's
 * availability is computed — the App Store DETAIL page and the install-toggle
 * UI arms:
 *
 *  1. AppStoreDetailPage::mount() / getModuleProperty() — the LIST page hides
 *     the module via forSector(), but the detail page is directly reachable by
 *     URL/bookmark. An excluded tenant must get a 404 there; a non-excluded
 *     sibling in the same sector must still see it.
 *  2. The toggle() / changeModuleInstalled() catch arms — an excluded install
 *     must surface the same clean refusal as the sector/dependency refusals,
 *     never an uncaught TenantExcludedException (a 500).
 *
 * Uses the REAL manifest pairing (business_directory ⇎ ncda), so the
 * prod-critical coupling is what is actually pinned.
 */
class ExcludeTenantsAppStoreGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    private const MODULE = 'business_directory';

    private const EXCLUDED_TENANT = 'ncda';

    /** A non-excluded sibling that legitimately shares NCDA's sector. */
    private const SIBLING_TENANT = 'api';

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);

        $this->assertSame(
            [self::EXCLUDED_TENANT],
            ModuleRegistry::get(self::MODULE)?->excludeTenants,
            'guard: this suite is meaningless unless the manifest still denylists ncda from business_directory',
        );
    }

    private function actingAsTenantAdmin($tenant): void
    {
        tenancy()->initialize($tenant);
        $admin = AdminUser::firstOrCreate(
            ['email' => 'admin@test.example'],
            ['name' => 'Admin', 'username' => 'admin_test', 'password' => bcrypt('x'), 'is_active' => true],
        );
        $this->actingAs($admin, 'admin');
    }

    // ── AppStoreDetailPage 404 guard ────────────────────────────────────

    public function test_detail_page_404s_for_the_excluded_tenant(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $this->actingAsTenantAdmin($ncda);

        try {
            $component = new AppStoreDetailPage;

            try {
                $component->mount(self::MODULE);
                $this->fail('Expected mount() to abort with 404 for the excluded tenant.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Defense-in-depth: render() reaches the page through getModuleProperty(),
     * not mount(), so the denylist guard must be re-applied there too.
     */
    public function test_get_module_property_404s_for_the_excluded_tenant_even_if_key_preset(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $this->actingAsTenantAdmin($ncda);

        try {
            $component = new AppStoreDetailPage;
            $component->moduleKey = self::MODULE;

            $this->expectException(HttpException::class);
            $component->getModuleProperty();
        } finally {
            tenancy()->end();
        }
    }

    /**
     * The `002` / `api` regression at the UI layer: a NON-excluded tenant in
     * the SAME sector must still reach the detail page.
     */
    public function test_detail_page_mounts_for_a_non_excluded_sibling_in_the_same_sector(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $sibling = $this->createTestTenant(self::SIBLING_TENANT);

        $this->assertSame(
            $ncda->sector_id,
            $sibling->sector_id,
            'guard: the sibling must share NCDA\'s sector, or this proves nothing about the pivot staying attached',
        );

        $this->actingAsTenantAdmin($sibling);

        try {
            $component = new AppStoreDetailPage;
            $component->mount(self::MODULE);

            $this->assertSame(self::MODULE, $component->moduleKey);
            $this->assertSame(self::MODULE, $component->getModuleProperty()->key);
        } finally {
            tenancy()->end();
        }
    }

    // ── Toggle-arm refusals (no 500) ────────────────────────────────────

    /**
     * AppStorePage::toggle() — an excluded install must surface the clean
     * refusal toast, not bubble TenantExcludedException into a 500, and must
     * write no install row.
     */
    public function test_app_store_page_toggle_install_refuses_cleanly_for_the_excluded_tenant(): void
    {
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $this->actingAsTenantAdmin($ncda);

        try {
            Livewire::test(AppStorePage::class)
                ->call('confirmToggle', self::MODULE, 'install')
                ->call('toggle')
                ->assertHasNoErrors()
                ->assertDispatched('notify', type: 'error');

            $this->assertDatabaseMissing('tenant_module', [
                'tenant_id' => $ncda->id,
                'module_key' => self::MODULE,
                'is_installed' => true,
            ], 'central');
        } finally {
            tenancy()->end();
        }
    }

    /**
     * AppStoreDetailPage::toggle() — same clean refusal from the detail page's
     * own install button.
     */
    public function test_detail_page_toggle_install_refuses_cleanly_for_the_excluded_tenant(): void
    {
        // The detail page mount() now 404s the excluded tenant, so exercise the
        // toggle() arm directly with the key preset — this is the belt-and-braces
        // guarantee that even a reached toggle() cannot 500.
        $ncda = $this->createTestTenant(self::EXCLUDED_TENANT);
        $this->actingAsTenantAdmin($ncda);

        try {
            $component = new AppStoreDetailPage;
            $component->moduleKey = self::MODULE;
            $component->confirmAction = 'install';

            // Must NOT throw.
            $component->toggle();

            $this->assertDatabaseMissing('tenant_module', [
                'tenant_id' => $ncda->id,
                'module_key' => self::MODULE,
                'is_installed' => true,
            ], 'central');
        } finally {
            tenancy()->end();
        }
    }
}
