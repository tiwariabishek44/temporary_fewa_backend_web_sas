<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * HTTP-level (cookie-aware) guard for the registration-payment 419 fix.
 *
 * The wizard logs the applicant in (Auth::login → SessionGuard::updateSession →
 * session migrate) at submit(), immediately before the payment step. The fix is
 * for the page to pull a fresh token from the always-public GET /session/csrf
 * endpoint after that login and patch it into <meta> + livewireScriptConfig.csrf,
 * so the next CSRF-protected step-6 request (slip upload / payWithSlip /
 * payWithEsewa) succeeds instead of 419-ing.
 *
 * This test runs the REAL `web` group (CSRF enforced, no WithoutMiddleware on
 * VerifyCsrfToken) to prove two things the fix depends on:
 *   1. /session/csrf returns the CURRENT session token after an in-request login.
 *   2. A CSRF-protected POST carrying that refreshed token succeeds (no 419)
 *      after the in-request login that rotated the session.
 *
 * NOTE on coverage: Livewire's own test harness (Livewire::test()) bypasses real
 * CSRF/session-cookie mechanics, so it cannot reproduce a genuine 419. The
 * component-level guard for the wiring lives in RegistrationWizardTest
 * (assertDispatched('registration-authenticated')); this test covers the HTTP
 * contract that wiring relies on.
 */
class RegistrationPaymentCsrfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Bypass tenancy host resolution only — VerifyCsrfToken stays in force.
        $this->withoutMiddleware([
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // Ad-hoc routes on the real `web` group (CSRF enforced) that mirror the
        // wizard boundary: a submit() that logs the user in, then a step-6 POST.
        Route::middleware('web')->group(function (): void {
            Route::post('/__repro/login-step', function () {
                $user = User::factory()->create();
                Auth::login($user); // migrate(true): rotates session id

                return response()->json(['ok' => true]);
            })->name('repro.login-step');

            Route::post('/__repro/pay-step', fn () => response()->json(['paid' => true]))
                ->name('repro.pay-step');
        });
    }

    public function test_session_csrf_returns_token_valid_for_the_post_login_session(): void
    {
        // 1) Mint a session + capture the token the page initially renders.
        $initialToken = $this->get(route('session.csrf'))->assertOk()->json('token');
        $this->assertIsString($initialToken);

        // 2) Submit → logs the applicant in mid-request (rotates the session).
        $this->withHeaders(['X-CSRF-TOKEN' => $initialToken])
            ->post('/__repro/login-step')
            ->assertOk();
        $this->assertAuthenticated();

        // 3) The page now fetches a fresh token from /session/csrf (the fix).
        $refreshedToken = $this->get(route('session.csrf'))->assertOk()->json('token');
        $this->assertIsString($refreshedToken);
        $this->assertNotEmpty($refreshedToken);

        // 4) The next step-6 POST carries the REFRESHED token → must NOT 419.
        $this->withHeaders(['X-CSRF-TOKEN' => $refreshedToken])
            ->post('/__repro/pay-step')
            ->assertOk();
    }
}
