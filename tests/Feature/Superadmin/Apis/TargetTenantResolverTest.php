<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Services\Superadmin\ApiTester\TargetTenantResolver;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TargetTenantResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_returns_preference_when_set(): void
    {
        $tenant = $this->makeTenant('pref-x', 'pref-x.test', isSystem: false);
        $admin = $this->makeAdmin(prefTenantId: $tenant->id);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($tenant->id, $resolved->id);
    }

    public function test_falls_back_to_config_matched_tenant_when_no_preference(): void
    {
        $configTenant = $this->makeTenant('cfg', 'test.fewaoms.com', isSystem: true);
        $this->makeTenant('other', 'other.test', isSystem: false);
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'test.fewaoms.com']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($configTenant->id, $resolved->id);
    }

    public function test_falls_back_to_first_system_tenant_when_config_tenant_missing(): void
    {
        $this->makeTenant('regular-z', 'z.test', isSystem: false, name: 'Z');
        $system = $this->makeTenant('system-a', 'system.test', isSystem: true, name: 'A');
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'nonexistent.test']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($system->id, $resolved->id);
    }

    public function test_falls_back_to_first_active_tenant_when_no_system_tenant(): void
    {
        $alpha = $this->makeTenant('alpha', 'alpha.test', isSystem: false, name: 'Alpha');
        $this->makeTenant('beta', 'beta.test', isSystem: false, name: 'Beta');
        $admin = $this->makeAdmin();

        config(['platform.api_tester.target_tenant_domain' => 'nope.test']);

        $resolved = app(TargetTenantResolver::class)->current($admin);

        $this->assertSame($alpha->id, $resolved->id);
    }

    public function test_current_domain_returns_primary_domain(): void
    {
        $tenant = $this->makeTenant('dom-x', 'dom-x.test', isSystem: true);
        $admin = $this->makeAdmin(prefTenantId: $tenant->id);

        $this->assertSame('dom-x.test', app(TargetTenantResolver::class)->currentDomain($admin));
    }

    public function test_list_available_returns_system_first_then_alpha(): void
    {
        $this->makeTenant('z-regular', 'z-reg.test', isSystem: false, name: 'Zulu');
        $this->makeTenant('m-system', 'm-sys.test', isSystem: true, name: 'Mike');
        $this->makeTenant('a-regular', 'a-reg.test', isSystem: false, name: 'Alpha');

        $list = app(TargetTenantResolver::class)->listAvailable()->pluck('id')->all();

        $this->assertSame(['m-system', 'a-regular', 'z-regular'], $list);
    }

    public function test_set_for_actor_persists(): void
    {
        $tenant = $this->makeTenant('persist', 'p.test', isSystem: false);
        $admin = $this->makeAdmin();

        app(TargetTenantResolver::class)->setForActor($admin, $tenant);

        $this->assertSame($tenant->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_throws_when_no_tenants_exist(): void
    {
        $admin = $this->makeAdmin();

        $this->expectException(\RuntimeException::class);

        app(TargetTenantResolver::class)->current($admin);
    }

    public function test_list_available_eager_loads_domains_for_every_tenant(): void
    {
        $a = $this->makeTenant('eager-a', 'a.test', isSystem: true);
        $b = $this->makeTenant('eager-b', 'b.test', isSystem: false);
        $c = $this->makeTenant('eager-c', 'c.test', isSystem: false);

        $list = app(TargetTenantResolver::class)->listAvailable();

        foreach ($list as $t) {
            $this->assertTrue($t->relationLoaded('domains'), "domains not eager-loaded on {$t->id}");
            $this->assertNotEmpty($t->domains, "domains collection empty on {$t->id}");
        }
    }

    public function test_primary_domain_for_uses_eager_loaded_collection(): void
    {
        $tenant = $this->makeTenant('cache-test', 'cache-test.test', isSystem: true);

        $loaded = Tenant::with(['domains' => fn ($q) => $q->orderBy('id')])->find($tenant->id);

        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();

        $domain = app(TargetTenantResolver::class)->primaryDomainFor($loaded);

        $queriesAfter = \Illuminate\Support\Facades\DB::getQueryLog();
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertSame('cache-test.test', $domain);
        $this->assertSame([], $queriesAfter, 'primaryDomainFor fired a query despite eager-loaded relation');
    }

    private function makeTenant(string $id, string $domain, bool $isSystem = false, ?string $name = null): Tenant
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => $name ?? ucfirst($id),
            'slug' => $id,
            'status' => 'active',
            'is_system' => $isSystem,
            'admin_email' => "admin-{$id}@fewaoms.test",
            'admin_name' => 'Admin '.$id,
        ]);
        $tenant->domains()->create(['domain' => $domain]);
        return $tenant;
    }

    private function makeAdmin(?string $prefTenantId = null): SuperadminUser
    {
        return SuperadminUser::create([
            'name' => 'Admin',
            'email' => 'admin+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $prefTenantId,
        ]);
    }
}
