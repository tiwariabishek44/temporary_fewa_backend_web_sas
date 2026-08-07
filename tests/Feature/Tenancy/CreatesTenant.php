<?php

namespace Tests\Feature\Tenancy;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;

trait CreatesTenant
{
    /**
     * Create a Tenant central row + ensure default sectors.
     * Does NOT create a per-tenant MySQL DB — relies on RefreshTwoDatabases
     * having already migrated lak_101 (the test tenant DB) so calls like
     * $tenant->run(fn() => AppSetting::create(...)) work directly there.
     *
     * Always call Event::fake([TenantCreated, TenantDeleted]) BEFORE the
     * first invocation of this method so the stancl pipeline is suppressed.
     */
    protected function createTestTenant(string $slug = 'test', string $sectorKey = 'cooperative'): Tenant
    {
        // Defensively suppress events in case caller forgot
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Migration 2026_05_08_110200 already inserts the 'generic' sector for
        // tenant backfill, so a count check is insufficient. Seed if the
        // requested sector key is missing. We instantiate the seeder directly
        // (rather than $this->seed()/Artisan::call('db:seed')) so its writes
        // occur inside the test's central-connection transaction — otherwise
        // they block on rows the test transaction holds and trip a lock-wait.
        if (! Sector::where('key', $sectorKey)->exists()) {
            (new SectorSeeder())->run();
        }

        $sector = Sector::where('key', $sectorKey)->first();

        $tenant = Tenant::create([
            'id' => $slug,
            'name' => ucfirst($slug),
            'slug' => $slug,
            'admin_email' => "admin@{$slug}.test",
            'admin_name' => 'Test Admin',
            'sector_id' => $sector->id,
            'status' => 'active',
        ]);

        // Force stancl to use the already-migrated test tenant DB
        // (lak_101 per phpunit.xml) instead of computing prefix+slug
        // (which would point to a non-existent 'tenant{slug}' database).
        $tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $tenant->save();

        return $tenant;
    }
}
