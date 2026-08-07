<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Anti-enumeration for the web forgot-password send path (audit finding LOW).
 *
 * POST /forgot-password must respond IDENTICALLY whether the email belongs to a
 * real active account, an inactive account, or no account at all — otherwise the
 * response leaks which emails are registered. Only a real, active account
 * actually receives an OTP; every case redirects to the reset page with the same
 * status flash and no validation errors.
 *
 * TENANCY: /forgot-password lives in routes/tenant-web.php (behind
 * module:cms_pages + guest:web), so it only resolves on a request carrying a
 * TENANT HOST — a bare-path request 404s before the controller runs. Mirrors
 * RegisterPhoneNormalizationApiTest: a real tenant + host-matching Domain, and
 * every request built through url().
 *
 * Fixtures are created inside $tenant->run() ON PURPOSE — tenancy binds a
 * SEPARATE `tenant` PDO session for the request, while RefreshDatabase wraps the
 * test body's `mysql` session in an uncommitted transaction, so factory rows
 * would be invisible to the request (the "known" account would look unknown and
 * the test would pass vacuously). See UpdatePasswordApiTest for the rationale.
 */
class ForgotPasswordEnumerationTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'forgotpw.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('forgotpw');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        RateLimiter::clear('central:otp:send:forgot_password:known@example.com');
        RateLimiter::clear('central:otp:send:forgot_password:inactive@example.com');
    }

    /**
     * https:// on purpose — these are `web`-group routes, so RedirectToCanonicalDomain
     * (prepended in bootstrap/app.php) 301s http -> https on a tenant host, which
     * would mask the behaviour under test.
     */
    private function url(string $path): string
    {
        return 'https://'.self::HOST.$path;
    }

    public function test_send_response_is_identical_for_known_unknown_and_inactive_email(): void
    {
        $this->tenant->run(function () {
            User::factory()->create(['email' => 'known@example.com', 'is_active' => true]);
            User::factory()->create(['email' => 'inactive@example.com', 'is_active' => false]);
        });

        $known = $this->from($this->url('/forgot-password'))->post($this->url('/forgot-password'), ['email' => 'known@example.com']);
        $unknown = $this->from($this->url('/forgot-password'))->post($this->url('/forgot-password'), ['email' => 'ghost@example.com']);
        $inactive = $this->from($this->url('/forgot-password'))->post($this->url('/forgot-password'), ['email' => 'inactive@example.com']);

        foreach ([['known@example.com', $known], ['ghost@example.com', $unknown], ['inactive@example.com', $inactive]] as [$email, $response]) {
            $response->assertRedirect(route('password.reset.show', ['email' => $email]));
            $response->assertSessionHasNoErrors();
            $response->assertSessionHas('status');
        }
    }
}
