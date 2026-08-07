<?php

namespace Tests\Feature\Admin\Reports;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ReportsPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_permissions_seeded_and_assigned(): void
    {
        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class]);

        $this->assertTrue(Permission::query()->where('name', 'reports.financial.view')->exists());
        $this->assertTrue(Permission::query()->where('name', 'reports.financial.export')->exists());
        $this->assertTrue(Permission::query()->where('name', 'reports.membership.view')->exists());
        $this->assertTrue(Permission::query()->where('name', 'reports.membership.export')->exists());

        $membershipOfficer = Role::query()->where('name', 'membership_officer')->first();
        $this->assertNotNull($membershipOfficer);

        $this->assertTrue($membershipOfficer->permissions()->where('name', 'reports.financial.view')->exists());
        $this->assertTrue($membershipOfficer->permissions()->where('name', 'reports.membership.view')->exists());
    }
}
