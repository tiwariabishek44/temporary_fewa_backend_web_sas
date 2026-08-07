<?php

namespace Tests\Feature\Modules;

use App\Livewire\Admin\AppStoreDetailPage;
use App\Models\AdminUser;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Closes two adversarial-review findings for the `ncda_business_directory`
 * tenant-exclusive module (manifest `only_tenants => ['ncda']`,
 * `default_sectors => []`). Complements NcdaBusinessDirectoryGateTest (the
 * request-time Settings::isModuleEnabled() gate) and
 * NcdaBusinessDirectoryInstallGuardTest (the install-time
 * guardSectorAllowsModule() gate) — those two are correct and untouched.
 *
 * Finding #1 (AppStoreDetailPage): mount()/getModuleProperty() previously
 * 404'd only when the module KEY was unknown — never checking
 * `only_tenants` — so any tenant admin could browse
 * /admin/app-store/ncda_business_directory. Fixed by adding the
 * only_tenants check in both places.
 *
 * Finding #2 (ModuleRegistry::forSector): because `default_sectors => []`,
 * `Module::belongsToSector()` is false for every sector, and
 * ModuleSectorSeeder therefore never attaches ncda_business_directory to
 * any sector's `module_sector` pivot. Left unpatched, the module could
 * NEVER appear in App Store / superadmin "Modules" lists for ANY tenant —
 * including ncda itself — breaking the documented rollout (superadmin →
 * Tenants → NCDA → Modules → install). Fixed by an optional, strictly
 * additive `$tenantSlug` overlay on `forSector()`.
 */
class NcdaBusinessDirectoryAppStoreVisibilityTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
    }

    // ── ModuleRegistry::forSector() overlay ─────────────────────────────

    public function test_for_sector_with_ncda_slug_includes_locked_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'ncda')->pluck('key')->all();

        $this->assertContains('ncda_business_directory', $keys);
    }

    public function test_for_sector_with_other_slug_excludes_locked_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();

        $this->assertNotContains('ncda_business_directory', $keys);
    }

    public function test_for_sector_without_slug_excludes_locked_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative')->pluck('key')->all();

        $this->assertNotContains('ncda_business_directory', $keys);
    }

    /**
     * Additive-only proof: for a NORMAL module (no `only_tenants`), passing a
     * non-matching tenant slug must not change the result set at all — the
     * overlay only ever appends allowlisted, not-yet-present modules.
     */
    public function test_for_sector_is_byte_identical_for_normal_modules_regardless_of_slug(): void
    {
        $withoutSlug = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        $withOtherSlug = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();

        sort($withoutSlug);
        sort($withOtherSlug);

        $this->assertSame($withoutSlug, $withOtherSlug);
        // Sanity: 'cooperative' does carry ordinary modules, so this isn't a
        // vacuous empty-set comparison.
        $this->assertContains('legal_documents', $withoutSlug);
        $this->assertNotContains('ncda_business_directory', $withoutSlug);
    }

    // ── AppStoreDetailPage ───────────────────────────────────────────────

    public function test_detail_page_404s_for_non_ncda_tenant(): void
    {
        $tenant = $this->createTestTenant('bdvisother', 'cooperative');
        $this->actingAsTenantAdmin($tenant);

        try {
            $component = new AppStoreDetailPage;

            try {
                $component->mount('ncda_business_directory');
                $this->fail('Expected mount() to abort with 404 for a non-ncda tenant.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        } finally {
            tenancy()->end();
        }
    }

    public function test_detail_page_mounts_for_ncda_tenant(): void
    {
        $tenant = $this->createTestTenant('ncda', 'cooperative');
        $this->actingAsTenantAdmin($tenant);

        try {
            $component = new AppStoreDetailPage;
            $component->mount('ncda_business_directory');

            $this->assertSame('ncda_business_directory', $component->moduleKey);
            $this->assertSame('ncda_business_directory', $component->getModuleProperty()->key);
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Defense-in-depth: getModuleProperty() independently re-resolves the
     * entry from ModuleRegistry and must re-apply the same only_tenants
     * guard, not merely rely on mount() having already checked it.
     */
    public function test_get_module_property_404s_for_non_ncda_tenant_even_if_key_preset(): void
    {
        $tenant = $this->createTestTenant('bdvisother2', 'cooperative');
        $this->actingAsTenantAdmin($tenant);

        try {
            $component = new AppStoreDetailPage;
            $component->moduleKey = 'ncda_business_directory';

            $this->expectException(HttpException::class);
            $component->getModuleProperty();
        } finally {
            tenancy()->end();
        }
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
}
