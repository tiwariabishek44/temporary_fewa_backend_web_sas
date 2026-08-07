<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\Tenants\TenantTable;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Tests\Concerns\RefreshTwoDatabases;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class TenantSystemFlagTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
    }

    public function test_system_tenants_render_a_system_badge_and_hide_destructive_actions(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);

        $system = Tenant::create([
            'id' => 'sys-tenant',
            'is_system' => true,
            'name' => 'API Test Tenant',
            'slug' => 'api-test',
            'status' => 'active',
            'admin_email' => 'admin@api-test.test',
            'admin_name' => 'Admin',
        ]);

        $regular = Tenant::create([
            'id' => 'reg-tenant',
            'is_system' => false,
            'name' => 'Acme Co',
            'slug' => 'acme',
            'status' => 'active',
            'admin_email' => 'admin@acme.test',
            'admin_name' => 'Admin',
        ]);

        $this->actingAs($admin, 'superadmin');

        $component = Livewire::test(TenantTable::class);

        $html = $component->html();
        $this->assertStringContainsString('data-tenant-id="reg-tenant" data-action="delete"', $html,
            'Regular tenant must show delete button');
        $this->assertStringNotContainsString('data-tenant-id="sys-tenant" data-action="delete"', $html,
            'System tenant must NOT show delete button');
        $this->assertStringContainsString('data-tenant-id="sys-tenant" data-system-badge', $html,
            'System tenant must show System badge');
    }

    public function test_request_deletion_refuses_for_system_tenant(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);

        $system = Tenant::create([
            'id' => 'sys-tenant-2',
            'is_system' => true,
            'name' => 'API Test Tenant 2',
            'slug' => 'api-test-2',
            'status' => 'active',
            'admin_email' => 'admin@api-test-2.test',
            'admin_name' => 'Admin',
        ]);

        $this->actingAs($admin, 'superadmin');

        Livewire::test(TenantTable::class)
            ->call('requestDeletion', $system->id);

        $system->refresh();
        $this->assertNotSame('pending_deletion', $system->status,
            'System tenant must not transition to pending_deletion');
        $this->assertNull($system->deletion_requested_at,
            'System tenant must not have deletion_requested_at set');
    }

    public function test_suspend_refuses_for_system_tenant(): void
    {
        $admin = SuperadminUser::create(['name' => 'Tester', 'email' => 'tester+'.uniqid().'@fewaoms.test', 'password' => bcrypt('x'), 'is_active' => true]);

        $system = Tenant::create([
            'id' => 'sys-tenant-3',
            'is_system' => true,
            'name' => 'API Test Tenant 3',
            'slug' => 'api-test-3',
            'status' => 'active',
            'admin_email' => 'admin@api-test-3.test',
            'admin_name' => 'Admin',
        ]);

        $this->actingAs($admin, 'superadmin');

        Livewire::test(TenantTable::class)
            ->call('suspend', $system->id);

        $system->refresh();
        $this->assertSame('active', $system->status,
            'System tenant must remain active when suspend is attempted');
    }

    public function test_is_system_defaults_to_false(): void
    {
        $tenant = Tenant::create([
            'id' => 'default-tenant',
            'name' => 'Default',
            'slug' => 'default',
            'status' => 'active',
            'admin_email' => 'admin@default.test',
            'admin_name' => 'Admin',
        ]);

        $this->assertFalse($tenant->isSystem());
        $this->assertFalse((bool) $tenant->is_system);
    }
}
