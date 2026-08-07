<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantModuleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        // Suppress stancl pipeline so Tenant::create doesn't try to create
        // a real tenant DB, and forceDelete doesn't try to drop one
        // (matches Phase 3 TenantSecretAuditTest pattern).
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'active',
        ]);
    }

    public function test_creates_pivot_row_with_install_metadata(): void
    {
        $row = TenantModule::create([
            'tenant_id' => $this->tenant->id,
            'module_key' => 'chats',
            'is_installed' => true,
            'installed_at' => now(),
            'install_metadata' => ['version_at_install' => '1.0', 'source' => 'provision'],
        ]);

        $row->refresh();
        $this->assertTrue($row->is_installed);
        $this->assertSame('1.0', $row->install_metadata['version_at_install']);
    }

    public function test_unique_constraint_per_tenant_module(): void
    {
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
    }

    public function test_cascade_delete_when_tenant_deleted(): void
    {
        TenantModule::create(['tenant_id' => $this->tenant->id, 'module_key' => 'chats']);
        $this->tenant->forceDelete();
        $this->assertSame(0, TenantModule::count());
    }
}
