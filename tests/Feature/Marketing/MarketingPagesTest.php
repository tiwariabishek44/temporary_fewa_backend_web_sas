<?php

namespace Tests\Feature\Marketing;

use App\Models\Plan;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Confirms the public marketing surface renders on a central host.
 * No DB writes assumed beyond what RefreshDatabase already provides.
 */
class MarketingPagesTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();

        // The web routes file scopes everything to {centraldomain} — pick the
        // first configured central host so the request actually matches.
        $centralDomains = config('tenancy.central_domains', []);
        if (empty($centralDomains)) {
            config(['tenancy.central_domains' => ['localhost']]);
        }
    }

    private function centralHost(): string
    {
        return config('tenancy.central_domains.0', 'localhost');
    }

    public function test_home_page_renders_for_central_host(): void
    {
        $this->get('http://' . $this->centralHost() . '/')
            ->assertStatus(200)
            ->assertSee('Run your organization', false)
            ->assertSee(route('marketing.signup.show'));
    }

    public function test_pricing_page_renders_with_no_plans(): void
    {
        $this->get('http://' . $this->centralHost() . '/pricing')
            ->assertStatus(200)
            ->assertSee('Plans coming soon');
    }

    public function test_pricing_page_lists_public_plans_only(): void
    {
        Plan::query()->create([
            'name' => 'Public Pro',
            'slug' => 'public-pro',
            'price_monthly' => 5000,
            'currency' => 'NPR',
            'included_modules' => ['membership'],
            'is_active' => true,
            'is_public' => true,
            'public_sort_order' => 1,
            'marketing_features_en' => ['Up to 500 members', 'SMS notifications'],
        ]);

        Plan::query()->create([
            'name' => 'Internal Legacy',
            'slug' => 'internal-legacy',
            'price_monthly' => 0,
            'currency' => 'NPR',
            'included_modules' => [],
            'is_active' => true,
            'is_public' => false,
        ]);

        $response = $this->get('http://' . $this->centralHost() . '/pricing');

        $response->assertStatus(200);
        $response->assertSee('Public Pro');
        $response->assertSee('Up to 500 members');
        $response->assertDontSee('Internal Legacy');
    }

    public function test_signup_form_renders_when_public_signup_enabled(): void
    {
        $this->get('http://' . $this->centralHost() . '/signup')
            ->assertStatus(200)
            ->assertSee('Create your workspace');
    }

    public function test_signup_check_subdomain_endpoint_returns_status(): void
    {
        $response = $this->get('http://' . $this->centralHost() . '/signup/check-subdomain?value=acme');

        $response->assertStatus(200)
            ->assertJson(['value' => 'acme', 'available' => true, 'status' => 'available']);
    }

    public function test_signup_check_subdomain_rejects_reserved_word(): void
    {
        $response = $this->get('http://' . $this->centralHost() . '/signup/check-subdomain?value=admin');

        $response->assertStatus(200)
            ->assertJson(['available' => false, 'status' => 'reserved']);
    }

    public function test_signup_check_subdomain_rejects_bad_format(): void
    {
        $response = $this->get('http://' . $this->centralHost() . '/signup/check-subdomain?value=Bad-_-format');

        $response->assertStatus(200)
            ->assertJson(['available' => false, 'status' => 'invalid']);
    }
}
