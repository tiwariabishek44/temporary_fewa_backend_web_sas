<?php

namespace Tests\Feature\Support;

use App\Livewire\User\Support\TicketCenter;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Routes the member Support ticket center at /dashboard/support. The route
 * lives in routes/tenant-web.php, which is only reachable through domain-based
 * tenancy identification (InitializeTenancyByDomainOrSubdomain), so the
 * signed-in and guest scenarios boot a real tenant + a registered Domain row
 * and hit the route over that host — the default test host ("localhost") is
 * a central domain and would otherwise 404 via PreventAccessFromCentralDomains
 * regardless of auth state.
 */
class MemberSupportRouteTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $tenantHost = 'yousupport-route-test.example';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('yousupport');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->tenantHost,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    public function test_member_route_is_registered(): void
    {
        $this->assertTrue(Route::has('dashboard.support.index'));
    }

    public function test_signed_in_member_sees_ticket_center(): void
    {
        $user = $this->tenant->run(fn () => User::factory()->create());

        $this->actingAs($user, 'web')
            ->get("http://{$this->tenantHost}/dashboard/support")
            ->assertOk()
            ->assertSeeLivewire(TicketCenter::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get("http://{$this->tenantHost}/dashboard/support")
            ->assertRedirect(route('login'));
    }
}
