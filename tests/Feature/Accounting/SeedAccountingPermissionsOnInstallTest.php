<?php

namespace Tests\Feature\Accounting;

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
 * Defense-in-depth: a tenant that enables accounting BETWEEN deploys must get
 * the seven accounting permissions immediately, via
 * SeedAccountingPermissionsOnInstall reacting to ModuleStateChanged. Mirrors
 * SeedSubOrgsPermissionsOnInstallTest.
 *
 * MERGE-GATE: needs a real tenant DB (RefreshTwoDatabases + MySQL 8). Run at the
 * merge gate, not on local MariaDB — see web/CLAUDE.md "Local dev & test env".
 */
class SeedAccountingPermissionsOnInstallTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    private const PERMISSIONS = [
        'accounting.view',
        'accounting.create',
        'accounting.update',
        'accounting.delete',
        'accounting.view_reports',
        'accounting.manage_categories',
        'accounting.export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();
    }

    public function test_installing_accounting_seeds_the_seven_permissions_in_the_tenant(): void
    {
        $tenant = $this->createTestTenant();

        // A properly-provisioned tenant's sector lists accounting in the
        // module_sector pivot (the module ships with default_sectors: ['*']).
        // Ensure the row exists so the install passes the sector guard.
        ModuleSector::query()->updateOrCreate(
            ['sector_id' => $tenant->sector_id, 'module_key' => 'accounting'],
            ['override_default_install' => null, 'sort_order' => 0]
        );

        app(ModuleStateService::class)
            ->setInstalled($tenant, 'accounting', true);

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
