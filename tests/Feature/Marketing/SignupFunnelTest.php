<?php

namespace Tests\Feature\Marketing;

use App\Jobs\ProvisionTenantJob;
use App\Mail\SignupVerificationMail;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\Tenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\SharesCentralWithDefaultConnection;
use Tests\TestCase;

class SignupFunnelTest extends TestCase
{
    use RefreshDatabase;
    use SharesCentralWithDefaultConnection;

    protected $connectionsToTransact = ['mysql'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareCentralWithDefaultConnection();
    }

    private function host(): string
    {
        $hosts = config('tenancy.central_domains', []);
        if (empty($hosts)) {
            config(['tenancy.central_domains' => ['localhost']]);
            return 'localhost';
        }
        return $hosts[0];
    }

    public function test_signup_form_rejects_reserved_subdomain(): void
    {
        Mail::fake();

        $response = $this->post('http://' . $this->host() . '/signup', [
            'organization_name' => 'Acme',
            'admin_name' => 'Pranjal',
            'admin_email' => 'p@example.com',
            'chosen_subdomain' => 'admin',
            'terms_accepted' => '1',
        ]);

        $response->assertSessionHasErrors('chosen_subdomain');
        $this->assertSame(0, SignupRequest::query()->count());
        Mail::assertNothingSent();
    }

    public function test_signup_form_rejects_invalid_subdomain_format(): void
    {
        Mail::fake();

        $response = $this->post('http://' . $this->host() . '/signup', [
            'organization_name' => 'Acme',
            'admin_name' => 'Pranjal',
            'admin_email' => 'p@example.com',
            'chosen_subdomain' => 'AB-_-CD',
            'terms_accepted' => '1',
        ]);

        $response->assertSessionHasErrors('chosen_subdomain');
        Mail::assertNothingSent();
    }

    public function test_signup_form_requires_terms_acceptance(): void
    {
        $response = $this->post('http://' . $this->host() . '/signup', [
            'organization_name' => 'Acme',
            'admin_name' => 'Pranjal',
            'admin_email' => 'p@example.com',
            'chosen_subdomain' => 'acme',
        ]);

        $response->assertSessionHasErrors('terms_accepted');
    }

    public function test_valid_signup_creates_request_and_sends_email(): void
    {
        Mail::fake();
        $plan = Plan::query()->create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price_monthly' => 1000,
            'currency' => 'NPR',
            'included_modules' => ['membership'],
            'is_active' => true,
            'is_public' => true,
        ]);

        $response = $this->post('http://' . $this->host() . '/signup', [
            'organization_name' => 'Acme Co-op',
            'admin_name' => 'Pranjal Pandey',
            'admin_email' => 'pranjal@example.com',
            'admin_phone' => '+977-9800000000',
            'chosen_subdomain' => 'acme',
            'chosen_plan_id' => $plan->id,
            'terms_accepted' => '1',
        ]);

        $response->assertRedirect(route('marketing.signup.sent'));

        $request = SignupRequest::query()->first();
        $this->assertNotNull($request);
        $this->assertSame('acme', $request->chosen_subdomain);
        $this->assertSame('pranjal@example.com', $request->admin_email);
        $this->assertSame($plan->id, $request->chosen_plan_id);
        $this->assertSame(SignupRequest::STATUS_PENDING, $request->status);
        $this->assertNotNull($request->verification_token);
        $this->assertTrue($request->expires_at->isFuture());

        Mail::assertSent(SignupVerificationMail::class, 1);
        Mail::assertSent(SignupVerificationMail::class, fn ($mail) => $mail->hasTo('pranjal@example.com'));
    }

    public function test_subdomain_held_by_pending_signup_is_blocked(): void
    {
        SignupRequest::create([
            'id' => '00000000-0000-0000-0000-000000000001',
            'organization_name' => 'First',
            'admin_name' => 'First Admin',
            'admin_email' => 'first@example.com',
            'chosen_subdomain' => 'acme',
            'verification_token' => str_repeat('a', 64),
            'status' => SignupRequest::STATUS_PENDING,
            'expires_at' => now()->addHour(),
        ]);

        Mail::fake();

        $response = $this->post('http://' . $this->host() . '/signup', [
            'organization_name' => 'Second',
            'admin_name' => 'Second Admin',
            'admin_email' => 'second@example.com',
            'chosen_subdomain' => 'acme',
            'terms_accepted' => '1',
        ]);

        $response->assertSessionHasErrors('chosen_subdomain');
        $this->assertSame(1, SignupRequest::query()->count());
    }

    public function test_verify_endpoint_dispatches_provisioning_and_creates_tenant(): void
    {
        Bus::fake();
        // Stancl tenancy auto-creates a real MySQL DB on TenantCreated; fake it.
        Event::fake([TenantCreated::class]);

        $request = SignupRequest::create([
            'id' => '00000000-0000-0000-0000-000000000002',
            'organization_name' => 'Bravo Coop',
            'admin_name' => 'Bravo Admin',
            'admin_email' => 'bravo@example.com',
            'chosen_subdomain' => 'bravo',
            'verification_token' => str_repeat('b', 64),
            'status' => SignupRequest::STATUS_PENDING,
            'expires_at' => now()->addHour(),
        ]);

        $response = $this->get('http://' . $this->host() . '/signup/verify/' . $request->verification_token);

        $response->assertRedirect();

        $request->refresh();
        $this->assertSame(SignupRequest::STATUS_VERIFIED, $request->status);
        $this->assertNotNull($request->verified_at);
        $this->assertSame('bravo', $request->tenant_id);

        $tenant = Tenant::query()->find('bravo');
        $this->assertNotNull($tenant);
        $this->assertSame('signup', $tenant->created_via);
        $this->assertSame('Bravo Coop', $tenant->name);

        Bus::assertDispatched(ProvisionTenantJob::class);
    }

    public function test_verify_endpoint_with_expired_token_returns_failure_view(): void
    {
        $request = SignupRequest::create([
            'id' => '00000000-0000-0000-0000-000000000003',
            'organization_name' => 'Charlie',
            'admin_name' => 'Charlie Admin',
            'admin_email' => 'charlie@example.com',
            'chosen_subdomain' => 'charlie',
            'verification_token' => str_repeat('c', 64),
            'status' => SignupRequest::STATUS_PENDING,
            'expires_at' => now()->subHour(),
        ]);

        $response = $this->get('http://' . $this->host() . '/signup/verify/' . $request->verification_token);

        $response->assertStatus(200);
        $response->assertSee(__('marketing.signup.verify_failed.expired'));

        $request->refresh();
        $this->assertSame(SignupRequest::STATUS_EXPIRED, $request->status);
    }

    public function test_verify_endpoint_with_unknown_token_returns_failure_view(): void
    {
        $response = $this->get('http://' . $this->host() . '/signup/verify/' . str_repeat('x', 64));

        $response->assertStatus(200);
        $response->assertSee(__('marketing.signup.verify_failed.unknown'));
    }

    public function test_status_endpoint_reports_pending_when_tenant_not_provisioned(): void
    {
        $request = SignupRequest::create([
            'id' => '00000000-0000-0000-0000-000000000004',
            'organization_name' => 'Delta',
            'admin_name' => 'Delta Admin',
            'admin_email' => 'delta@example.com',
            'chosen_subdomain' => 'delta',
            'verification_token' => str_repeat('d', 64),
            'status' => SignupRequest::STATUS_PENDING,
            'expires_at' => now()->addHour(),
        ]);

        $response = $this->get('http://' . $this->host() . '/signup/status/' . $request->id);

        $response->assertStatus(200)
            ->assertJson(['state' => 'pending']);
    }

    public function test_status_endpoint_returns_ready_with_login_url_when_tenant_active(): void
    {
        Event::fake([TenantCreated::class]);

        $tenant = Tenant::create([
            'id' => 'echo',
            'name' => 'Echo Coop',
            'slug' => 'echo',
            'status' => 'active',
            'admin_email' => 'echo@example.com',
            'admin_name' => 'Echo Admin',
            'created_via' => 'signup',
            'settings' => [],
            'data' => [],
        ]);

        $request = SignupRequest::create([
            'id' => '00000000-0000-0000-0000-000000000005',
            'organization_name' => 'Echo Coop',
            'admin_name' => 'Echo Admin',
            'admin_email' => 'echo@example.com',
            'chosen_subdomain' => 'echo',
            'verification_token' => str_repeat('e', 64),
            'status' => SignupRequest::STATUS_VERIFIED,
            'verified_at' => now(),
            'expires_at' => now()->addHour(),
            'tenant_id' => 'echo',
        ]);

        $response = $this->get('http://' . $this->host() . '/signup/status/' . $request->id);

        $response->assertStatus(200);
        $payload = $response->json();
        $this->assertSame('ready', $payload['state']);
        $this->assertNotNull($payload['login_url']);
        $this->assertStringContainsString('echo.', $payload['login_url']);
        $this->assertStringContainsString('/auth/signup-login/', $payload['login_url']);

        $request->refresh();
        $this->assertNotNull($request->login_token);
        $this->assertNull($request->login_token_used_at);
    }

    public function test_signup_disabled_redirects_form_when_setting_off(): void
    {
        \App\Models\PlatformSetting::set('signup.public_enabled', false);

        $this->get('http://' . $this->host() . '/signup')
            ->assertRedirect(route('marketing.signup.disabled'));
    }
}
