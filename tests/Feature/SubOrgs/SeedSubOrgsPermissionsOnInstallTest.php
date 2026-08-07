<?php

namespace Tests\Feature\SubOrgs;

use App\Models\ModuleSector;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Modules\ModuleStateService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Defense-in-depth: a tenant that enables suborgs BETWEEN deploys must get
 * the two suborgs permissions immediately, via SeedSubOrgsPermissionsOnInstall
 * reacting to ModuleStateChanged. Mirrors FormGeneratorInstallListenerTest.
 */
class SeedSubOrgsPermissionsOnInstallTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    private const PERMISSIONS = [
        'suborgs.view',
        'suborgs.manage',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_installing_suborgs_seeds_the_two_permissions_in_the_tenant(): void
    {
        $tenant = $this->createTestTenant();

        // A properly-provisioned tenant's sector lists suborgs in the
        // module_sector pivot (the module ships with default_sectors: ['*']).
        // Ensure the row exists so the install passes the sector guard — mirrors
        // ModuleStateServiceSectorGuardTest::test_install_allowed_when_pivot_row_exists.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'suborgs'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)
            ->setInstalled($tenant, 'suborgs', true);

        $tenant->run(function () {
            foreach (self::PERMISSIONS as $name) {
                $this->assertTrue(
                    Permission::query()->where('name', $name)->exists(),
                    "Expected permission {$name} to exist in tenant after install."
                );
            }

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
