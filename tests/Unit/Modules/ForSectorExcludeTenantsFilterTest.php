<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * Fast, DB-free coverage of the `exclude_tenants` visibility DENYLIST in
 * ModuleRegistry::forSector() — the inverse of the `only_tenants` allowlist
 * covered by ForSectorOnlyTenantsFilterTest, and the root-cause guard for the
 * NCDA duplicate directory.
 *
 * The shape being defended: a SHARED module that a sector legitimately carries
 * (business_directory ↔ pharma, relied on by tenants `002` and `api`) must
 * still be subtracted for the ONE tenant that must never hold it (`ncda`, which
 * runs the `ncda_business_directory` fork). Without the subtraction the module
 * shows up in NCDA's own App Store, one click away from re-creating the
 * duplicate admin group / public pages / API that this whole change removes.
 *
 * No `sectors` / `module_sector` rows exist in this unit context, so
 * sectorModuleKeys() returns null and forSector() takes the manifest-fallback
 * path — the same path the only_tenants test pins.
 */
class ForSectorExcludeTenantsFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        config(['modules' => [
            'members' => [
                'name' => 'Members',
                'default_sectors' => ['*'],
                'default_install' => true,
            ],
            // The real shape: a shared, sector-attached module that denylists a
            // single tenant slug.
            'shared_directory' => [
                'name' => 'Shared Directory',
                'default_sectors' => ['*'],
                'default_install' => false,
                'exclude_tenants' => ['ncda'],
            ],
            // Multi-tenant denylist — the mechanism is generic, not an ncda
            // special case.
            'shared_two' => [
                'name' => 'Shared Two',
                'default_sectors' => ['cooperative'],
                'default_install' => false,
                'exclude_tenants' => ['ncda', 'someother'],
            ],
        ]]);
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    public function test_excluded_tenant_does_not_see_the_module(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'ncda')->pluck('key')->all();

        $this->assertContains('members', $keys, 'unrelated modules must be untouched');
        $this->assertNotContains('shared_directory', $keys, 'an excluded tenant must never be offered the module');
        $this->assertNotContains('shared_two', $keys);
    }

    public function test_non_excluded_tenant_in_the_same_sector_still_sees_the_module(): void
    {
        // This is the constraint that ruled out simply detaching the sector
        // pivot: siblings in the SAME sector (prod: `002`, `api`) must keep it.
        $keys = ModuleRegistry::forSector('cooperative', 'api')->pluck('key')->all();

        $this->assertContains('shared_directory', $keys);
        $this->assertContains('shared_two', $keys);
    }

    public function test_second_slug_on_the_denylist_is_also_excluded(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'someother')->pluck('key')->all();

        $this->assertContains('shared_directory', $keys, 'only listed slugs are denied');
        $this->assertNotContains('shared_two', $keys);
    }

    public function test_null_tenant_identifies_nobody_so_nothing_is_subtracted(): void
    {
        // Central / tenant-create preview: no slug ⇒ no exclusion. The module
        // still belongs to the sector for every tenant that is not denylisted.
        $keys = ModuleRegistry::forSector('cooperative')->pluck('key')->all();

        $this->assertContains('shared_directory', $keys);
        $this->assertContains('shared_two', $keys);
    }

    public function test_real_manifest_excludes_ncda_from_the_legacy_business_directory(): void
    {
        ModuleRegistry::flush();
        config(['modules' => require config_path('modules.php')]);

        // `trade` is one of business_directory's real default_sectors, so the
        // manifest-fallback path lists it here for a normal tenant.
        $ncda = ModuleRegistry::forSector('trade', 'ncda')->pluck('key')->all();
        $lak = ModuleRegistry::forSector('trade', 'lak')->pluck('key')->all();

        $this->assertNotContains(
            'business_directory',
            $ncda,
            'the legacy business_directory must never surface for the ncda tenant — it runs the ncda_business_directory fork',
        );

        $this->assertContains(
            'business_directory',
            $lak,
            'every OTHER tenant keeps the module — the denylist is per-tenant, it does not retire the module',
        );

        $this->assertSame(
            ['ncda'],
            ModuleRegistry::get('business_directory')?->excludeTenants,
            'the manifest denylist itself is the guard; keep it explicit',
        );
    }
}
