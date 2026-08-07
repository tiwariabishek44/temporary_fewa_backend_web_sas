<?php

namespace Tests\Feature\Adr;

use App\Models\ModuleSector;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TenantModule;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Defense-in-depth: a tenant that enables adr_reporting BETWEEN deploys must get
 * the four ADR permissions (and the adr_reviewer role) immediately, via
 * SeedAdrPermissionsOnInstall reacting to ModuleStateChanged. Mirrors
 * SeedSubOrgsPermissionsOnInstallTest.
 *
 * MERGE-GATE: needs a real tenant DB (RefreshTwoDatabases + MySQL 8). Run at the
 * merge gate, not on local MariaDB — see web/CLAUDE.md "Local dev & test env".
 */
class SeedAdrPermissionsOnInstallTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    private const PERMISSIONS = [
        'adr.reports.view',
        'adr.reports.feedback',
        'adr.reports.transition',
        'adr.reports.export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_installing_adr_reporting_seeds_the_four_permissions_in_the_tenant(): void
    {
        $tenant = $this->createTestTenant();

        // adr_reporting `requires: ['members']`; a provisioned tenant has members
        // installed. Record the install so guardDependenciesMet() passes.
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'module_key' => 'members'],
            ['is_installed' => true]
        );

        // A properly-provisioned tenant's sector lists adr_reporting in the
        // module_sector pivot (the module ships with default_sectors: ['*']).
        // Ensure the row exists so the install passes the sector guard.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'adr_reporting'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)
            ->setInstalled($tenant, 'adr_reporting', true);

        $tenant->run(function () {
            foreach (self::PERMISSIONS as $name) {
                $this->assertTrue(
                    Permission::query()->where('name', $name)->exists(),
                    "Expected permission {$name} to exist in tenant after install."
                );
            }

            // The seeder also creates the ADR Reviewer role bundling the three
            // review-side permissions (not export).
            $this->assertTrue(
                Role::query()->where('name', 'adr_reviewer')->exists(),
                'Expected the adr_reviewer role to exist after install.'
            );

            $superadmin = Role::query()->where('name', 'superadmin')->first();
            if ($superadmin !== null) {
                foreach (self::PERMISSIONS as $name) {
                    $this->assertTrue(
                        $superadmin->permissions()->where('name', $name)->exists(),
                        "Expected superadmin to have {$name} after install."
                    );
                }
            }
        });
    }
}
