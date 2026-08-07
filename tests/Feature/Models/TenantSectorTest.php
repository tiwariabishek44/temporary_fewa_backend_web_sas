<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Suppress stancl pipeline so Tenant::create doesn't try to create
        // a real tenant DB (Phase 3 + Task 5 pattern).
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_tenant_belongs_to_a_sector(): void
    {
        $this->seed(SectorSeeder::class);
        $coop = Sector::where('key', 'cooperative')->first();

        $tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $coop->id, 'status' => 'active',
        ]);

        $this->assertSame('cooperative', $tenant->fresh()->sector->key);
    }

    public function test_backfill_assigns_existing_tenants_to_generic(): void
    {
        // Insert a tenant directly with sector_id NULL (simulating "existed before this migration")
        \DB::connection('central')->table('tenants')->insert([
            'id' => 'legacy', 'name' => 'Legacy', 'slug' => 'legacy',
            'admin_email' => 'x@y.com', 'admin_name' => 'X',
            'sector_id' => null, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->seed(SectorSeeder::class);
        \App\Support\Modules\BackfillTenantSectors::run();

        $legacy = Tenant::find('legacy');
        $this->assertSame('generic', $legacy->sector->key);
    }
}
