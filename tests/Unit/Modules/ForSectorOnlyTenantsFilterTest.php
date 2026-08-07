<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * Fast, DB-free coverage of the `only_tenants` visibility hard-lock in
 * ModuleRegistry::forSector(). No `sectors`/`module_sector` rows exist in this
 * unit context, so sectorModuleKeys() returns null and forSector() takes the
 * manifest-fallback path — which is exactly where a `*` (or wildcard-adjacent)
 * locked module could otherwise leak. This isolates the additive-overlay +
 * final-reject filter logic from the tenancy/central-DB harness.
 */
class ForSectorOnlyTenantsFilterTest extends TestCase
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
            // A locked module that ALSO declares a wildcard sector — the pre-fix
            // leak: belongsToSector() returns true for every sector, so the
            // manifest fallback would surface it for everyone without the final
            // reject filter.
            'locked_wild' => [
                'name' => 'Locked Wild',
                'default_sectors' => ['*'],
                'default_install' => false,
                'only_tenants' => ['ncda'],
            ],
            // A locked module living in no sector (the real shape, e.g.
            // ncda_business_directory / availability_networks) — reaches the
            // allowlisted tenant only via the additive overlay.
            'locked_empty' => [
                'name' => 'Locked Empty',
                'default_sectors' => [],
                'default_install' => false,
                'only_tenants' => ['ncda'],
            ],
        ]]);
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    public function test_null_tenant_excludes_all_locked_modules(): void
    {
        $keys = ModuleRegistry::forSector('cooperative')->pluck('key')->all();

        $this->assertContains('members', $keys);
        $this->assertNotContains('locked_wild', $keys, 'a wildcard-sector locked module must not leak to the null caller');
        $this->assertNotContains('locked_empty', $keys);
    }

    public function test_non_allowlisted_tenant_excludes_all_locked_modules(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();

        $this->assertContains('members', $keys);
        $this->assertNotContains('locked_wild', $keys, 'a wildcard-sector locked module must not leak to a non-allowlisted tenant');
        $this->assertNotContains('locked_empty', $keys);
    }

    public function test_allowlisted_tenant_includes_both_locked_modules(): void
    {
        $keys = ModuleRegistry::forSector('cooperative', 'ncda')->pluck('key')->all();

        $this->assertContains('members', $keys);
        $this->assertContains('locked_wild', $keys);
        $this->assertContains('locked_empty', $keys, 'the additive overlay must pull in a no-sector locked module for its tenant');
    }

    public function test_normal_module_set_is_slug_independent(): void
    {
        $none = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        $other = ModuleRegistry::forSector('cooperative', 'othertenant')->pluck('key')->all();
        sort($none);
        sort($other);

        $this->assertSame($none, $other);
        $this->assertSame(['members'], $none, 'only the unlocked module survives for a non-allowlisted / null caller');
    }
}
