<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PurgeOnDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_force_delete_dispatches_purge_job(): void
    {
        Bus::fake();
        $t = Tenant::create([
            'id' => '12121212-1212-1212-1212-121212121212',
            'name' => 'D', 'slug' => 'd',
            'admin_email' => 'a@d.test', 'admin_name' => 'D Admin',
        ]);
        $t->forceDelete();
        Bus::assertDispatched(
            PurgeTenantFiles::class,
            fn ($j) => $j->tenantId === '12121212-1212-1212-1212-121212121212',
        );
    }

    public function test_force_delete_does_NOT_dispatch_purge_when_grace_period_active(): void
    {
        Bus::fake();
        $t = Tenant::create([
            'id' => '13131313-1313-1313-1313-131313131313',
            'name' => 'Grace', 'slug' => 'grace',
            'admin_email' => 'a@g.test', 'admin_name' => 'Grace Admin',
            'deletion_scheduled_at' => now()->addDays(7),
        ]);
        $t->forceDelete();
        Bus::assertNotDispatched(PurgeTenantFiles::class);
    }
}
