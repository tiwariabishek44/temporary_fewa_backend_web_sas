<?php

namespace Tests\Feature\Modules;

use App\Models\ModuleSector;
use App\Models\Sector;
use App\Support\Modules\ModuleRegistry;
use Database\Seeders\ModuleSectorSeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The list/visibility hard-lock for tenant-exclusive modules
 * (`only_tenants` non-empty). Three modules are locked to the `ncda` tenant:
 * `ncda_business_directory`, `availability_networks` (the "Medicine
 * Availability Locator") and `medicines` (the "Medicines Catalog" powering the
 * ADR/Recall drug pickers). All three carry `default_sectors => []`, so they
 * belong to no sector pivot and must surface ONLY when
 * `ModuleRegistry::forSector()` resolves for the `ncda` slug — never for any
 * other tenant, and never for the null (central / tenant-create-preview)
 * caller.
 *
 * Complements NcdaBusinessDirectoryAppStoreVisibilityTest (which predates the
 * availability_networks / medicines locks and the final hard filter): the tests
 * here cover both later locks and, crucially, prove the filter defeats
 * FORCE-INSERTED stray `module_sector` pivot rows — the additive overlay alone
 * could not remove such a row, so this exercises the reject() step directly.
 * `medicines` in particular really was pivot-attached to sectors in production
 * before this lock, which is exactly the state simulated below.
 */
class OnlyTenantsModuleVisibilityLockTest extends TestCase
{
    use RefreshDatabase;

    private const LOCKED = ['ncda_business_directory', 'availability_networks', 'medicines'];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
        $this->seed([SectorSeeder::class, ModuleSectorSeeder::class]);
    }

    /** How many times $key appears in the resolved module list. */
    private function occurrences(string $sectorKey, ?string $tenantSlug, string $key): int
    {
        return ModuleRegistry::forSector($sectorKey, $tenantSlug)
            ->filter(fn ($m) => $m->key === $key)
            ->count();
    }

    public function test_ncda_slug_includes_every_locked_module_exactly_once(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'ncda')->pluck('key')->all();

        foreach (self::LOCKED as $key) {
            $this->assertContains($key, $keys, "{$key} must surface for the ncda tenant");
            // The additive overlay dedupes against the base result. Assert that
            // invariant rather than trusting it — a double-add would render the
            // module twice in the App Store / superadmin module lists.
            $this->assertSame(
                1,
                $this->occurrences('cooperative', 'ncda', $key),
                "{$key} must appear exactly once for the ncda tenant",
            );
        }
    }

    public function test_non_ncda_slug_excludes_every_locked_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();

        foreach (self::LOCKED as $key) {
            $this->assertNotContains($key, $keys, "{$key} must be hidden from a non-ncda tenant");
        }
    }

    public function test_null_tenant_excludes_every_locked_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative')->pluck('key')->all();

        foreach (self::LOCKED as $key) {
            $this->assertNotContains($key, $keys, "{$key} must be hidden from the null/central caller");
        }
    }

    /**
     * The core regression: a stray `module_sector` row attaching a locked
     * module to a sector must NOT leak it to a non-allowlisted tenant. The
     * additive overlay can't remove a row it never added — only the final
     * reject() filter can. Yet the SAME stray row must still resolve for ncda,
     * and EXACTLY ONCE: the row puts the module in the base sector result while
     * the overlay also matches it, so a missing dedup would list it twice.
     */
    public function test_force_inserted_pivot_rows_are_filtered_for_non_ncda_but_kept_once_for_ncda(): void
    {
        $coopId = Sector::where('key', 'cooperative')->firstOrFail()->id;

        // Simulate legacy/buggy data: locked modules wrongly attached to a
        // sector pivot (the very thing the toggleModule + seeder guards now
        // prevent going forward). This is medicines' real prod shape.
        foreach (['availability_networks', 'medicines'] as $i => $key) {
            ModuleSector::create([
                'sector_id' => $coopId,
                'module_key' => $key,
                'sort_order' => 990 + $i,
            ]);
        }
        ModuleRegistry::flush(); // sector-keys cache must re-read the new pivot rows

        $otherKeys = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();
        $nullKeys = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        $ncdaKeys = ModuleRegistry::forSector('cooperative', 'ncda')->pluck('key')->all();

        foreach (['availability_networks', 'medicines'] as $key) {
            $this->assertNotContains(
                $key,
                $otherKeys,
                "a stray pivot row must not leak {$key} to a non-allowlisted tenant",
            );
            $this->assertNotContains(
                $key,
                $nullKeys,
                "a stray pivot row must not leak {$key} to the null caller",
            );
            $this->assertContains(
                $key,
                $ncdaKeys,
                "the allowlisted ncda tenant still sees {$key} even via a pivot row",
            );
            $this->assertSame(
                1,
                $this->occurrences('cooperative', 'ncda', $key),
                "{$key} must not be double-added for ncda when a stray pivot row also exists (base + overlay)",
            );
        }
    }

    /**
     * Normal (unlocked) modules are untouched by the lock machinery: passing a
     * non-matching slug must return the exact same set as passing none.
     */
    public function test_normal_modules_are_unaffected_by_slug(): void
    {
        $withoutSlug = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        $withOtherSlug = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();
        sort($withoutSlug);
        sort($withOtherSlug);

        $this->assertSame($withoutSlug, $withOtherSlug);
        // Sanity: the sector genuinely carries ordinary modules.
        $this->assertNotEmpty($withoutSlug);
        foreach (self::LOCKED as $key) {
            $this->assertNotContains($key, $withoutSlug);
        }
    }
}
