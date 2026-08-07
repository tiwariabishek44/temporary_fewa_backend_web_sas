<?php

namespace Tests\Feature\Forms;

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
 * Defense-in-depth: a tenant that enables form_generator BETWEEN deploys must
 * get the seven permissions immediately, via SeedFormGeneratorPermissionsOnInstall
 * reacting to ModuleStateChanged. Mirrors BusinessDirectoryInstallTest.
 */
class FormGeneratorInstallListenerTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    private const PERMISSIONS = [
        'form_generator.view',
        'form_generator.create',
        'form_generator.update',
        'form_generator.delete',
        'form_generator.publish',
        'form_generator.submissions.view',
        'form_generator.submissions.export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_installing_form_generator_seeds_the_seven_permissions_in_the_tenant(): void
    {
        $tenant = $this->createTestTenant();

        // A properly-provisioned tenant's sector lists form_generator in the
        // module_sector pivot (the module ships with default_sectors: ['*']).
        // Ensure the row exists so the install passes the sector guard — mirrors
        // ModuleStateServiceSectorGuardTest::test_install_allowed_when_pivot_row_exists.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'form_generator'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)
            ->setInstalled($tenant, 'form_generator', true);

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
