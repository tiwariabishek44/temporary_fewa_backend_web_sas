<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SuperadminUserPreferredTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_preferred_api_tester_tenant_id_is_fillable_and_persists(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-pref-test',
            'name' => 'Pref Test',
            'slug' => 'pref-test',
            'status' => 'active',
            'admin_email' => 'pref-test-admin@fewaoms.test',
            'admin_name' => 'Pref Test Admin',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);

        $this->assertSame($tenant->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_preferred_tenant_clears_when_tenant_deleted(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-pref-cascade',
            'name' => 'Cascade',
            'slug' => 'cascade',
            'status' => 'active',
            'admin_email' => 'cascade-admin@fewaoms.test',
            'admin_name' => 'Cascade Admin',
        ]);

        $admin = SuperadminUser::create([
            'name' => 'B',
            'email' => 'b+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);

        $tenant->forceDelete();

        $this->assertNull($admin->fresh()->preferred_api_tester_tenant_id);
    }
}
