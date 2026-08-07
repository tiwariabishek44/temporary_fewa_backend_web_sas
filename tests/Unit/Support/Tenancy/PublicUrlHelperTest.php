<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicUrlHelperTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_helper_builds_central_host_url_without_initializing_tenancy(): void
    {
        $t = Tenant::create([
            'id' => '66666666-6666-6666-6666-666666666666',
            'name' => 'Pub', 'slug' => 'pub',
            'admin_email' => 'a@p.test', 'admin_name' => 'P Admin',
        ]);
        $url = tenant_public_url($t, 'branding/logo.png');
        $this->assertStringEndsWith("/storage/tenant{$t->id}/branding/logo.png", $url);
        // should NOT have initialized tenancy as a side effect
        $this->assertNull(tenant());
    }

    public function test_helper_pins_to_first_central_domain(): void
    {
        config()->set('tenancy.central_domains', ['fewaoms.com']);

        $t = Tenant::create([
            'id' => '67676767-6767-6767-6767-676767676767',
            'name' => 'Pin', 'slug' => 'pin',
            'admin_email' => 'a@p.test', 'admin_name' => 'Pin Admin',
        ]);
        $url = tenant_public_url($t, 'branding/logo.png');
        $this->assertStringContainsString('fewaoms.com', $url);
        $this->assertStringEndsWith("/storage/tenant{$t->id}/branding/logo.png", $url);
    }
}
