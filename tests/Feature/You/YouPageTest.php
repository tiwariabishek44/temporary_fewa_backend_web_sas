<?php

namespace Tests\Feature\You;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The public /you page branches on auth: a signed-in member sees the
 * Facebook-style hero + shortcut grid + ID card/account; a guest sees the
 * inline sign-in card. Both render over the tenant host (the route lives in
 * tenant-web.php behind domain-based tenancy identification). Also guards the
 * hero extraction: /dashboard/profile must keep rendering the shared hero.
 */
class YouPageTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    private string $host = 'you-page-test.example';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);

        $this->tenant = $this->createTestTenant('youpage');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->host,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    public function test_member_you_page_shows_hero_and_shortcuts(): void
    {
        $user = $this->tenant->run(fn () => User::factory()->create());

        $this->actingAs($user, 'web')
            ->get("http://{$this->host}/you")
            ->assertOk()
            ->assertSee($user->name)                                    // hero
            ->assertSee('data-you-shortcut="notifications"', false);    // a shortcut tile
    }

    public function test_guest_you_page_shows_sign_in_card(): void
    {
        $this->get("http://{$this->host}/you")
            ->assertOk()
            ->assertSee('type="password"', false); // inline login card
    }

    /**
     * The hero used to be shared with /dashboard/profile. That page was folded into
     * /you, so the path now redirects here rather than rendering its own copy — and
     * it must NOT 404, because a dozen callers still link to it by route name.
     */
    public function test_dashboard_profile_redirects_to_the_you_hub(): void
    {
        $user = $this->tenant->run(fn () => User::factory()->create());

        $this->actingAs($user, 'web')
            ->get("http://{$this->host}/dashboard/profile")
            ->assertRedirect("http://{$this->host}/you");
    }
}
