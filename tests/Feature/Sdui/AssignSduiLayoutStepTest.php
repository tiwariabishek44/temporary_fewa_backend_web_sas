<?php

namespace Tests\Feature\Sdui;

use App\Jobs\ProvisionTenantJob;
use App\Models\Sector;
use App\Models\SduiLayout;
use App\Models\Tenant;
use Database\Seeders\SduiFederationLayoutSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers ProvisionTenantJob::stepAssignSduiLayout() in isolation.
 *
 * The step is `protected`, so we invoke it via reflection — this lets us test
 * the logic directly without running the full handle() pipeline (which would
 * require a real tenant DB, migrations, seeds, etc.).
 */
class AssignSduiLayoutStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function callStep(Tenant $tenant): array
    {
        $job = new ProvisionTenantJob($tenant->id);
        $method = new \ReflectionMethod(ProvisionTenantJob::class, 'stepAssignSduiLayout');
        $method->setAccessible(true);

        return $method->invoke($job, $tenant);
    }

    private function makeTenant(string $id, ?int $sectorId = null): Tenant
    {
        return Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $id,
            'admin_email' => "{$id}@example.com",
            'admin_name' => 'Admin',
            'sector_id' => $sectorId,
            'status' => 'provisioning',
        ]);
    }

    // -----------------------------------------------------------------------
    // Test 1: sector default present + in catalog
    // -----------------------------------------------------------------------

    public function test_sector_default_present_and_in_catalog_assigns_it(): void
    {
        $this->seed(SduiFederationLayoutSeeder::class);

        $sector = Sector::create([
            'key' => 'ngo',
            'name' => 'NGO',
            'default_layout_key' => 'federation',
            'sort_order' => 20,
        ]);

        $tenant = $this->makeTenant('sdui-t1', $sector->id);

        $result = $this->callStep($tenant);

        $this->assertTrue($result['assigned']);
        $this->assertSame('federation', $result['layout_key']);
        $this->assertSame('asset', $result['source']);
        $this->assertFalse($result['fallback']);

        $tenant->refresh();
        $this->assertSame('federation', data_get($tenant->platform_settings, 'sdui.layout_key'));
        $this->assertSame('asset', data_get($tenant->platform_settings, 'sdui.source'));
    }

    // -----------------------------------------------------------------------
    // Test 2: sector default NOT in catalog → falls back to federation
    // -----------------------------------------------------------------------

    public function test_sector_default_not_in_catalog_falls_back_to_federation(): void
    {
        // federation IS published; 'cooperative' layout is NOT seeded
        $this->seed(SduiFederationLayoutSeeder::class);

        $sector = Sector::create([
            'key' => 'cooperative',
            'name' => 'Cooperative',
            'default_layout_key' => 'cooperative', // not in catalog
            'sort_order' => 10,
        ]);

        $tenant = $this->makeTenant('sdui-t2', $sector->id);

        $result = $this->callStep($tenant);

        $this->assertTrue($result['assigned']);
        $this->assertSame('federation', $result['layout_key']);
        $this->assertSame('asset', $result['source']);
        $this->assertTrue($result['fallback']);

        $tenant->refresh();
        $this->assertSame('federation', data_get($tenant->platform_settings, 'sdui.layout_key'));
    }

    // -----------------------------------------------------------------------
    // Test 3: no published layouts at all → nothing written
    // -----------------------------------------------------------------------

    public function test_no_published_layouts_skips_write(): void
    {
        // No layouts seeded
        $sector = Sector::create([
            'key' => 'trade',
            'name' => 'Trade',
            'default_layout_key' => 'federation',
            'sort_order' => 40,
        ]);

        $tenant = $this->makeTenant('sdui-t3', $sector->id);

        $result = $this->callStep($tenant);

        $this->assertFalse($result['assigned']);
        $this->assertSame('no published layouts', $result['reason']);

        $tenant->refresh();
        $this->assertNull(data_get($tenant->platform_settings, 'sdui.layout_key'));
    }

    // -----------------------------------------------------------------------
    // Test 4: best-effort — null sector must not throw
    // -----------------------------------------------------------------------

    public function test_null_sector_does_not_throw(): void
    {
        // Tenant with no sector_id (sector relation returns null)
        $tenant = $this->makeTenant('sdui-t4', null);

        $result = $this->callStep($tenant);

        // Must return an array — assigned=false is fine (no layouts exist either)
        $this->assertIsArray($result);
        $this->assertFalse($result['assigned']);
    }
}
