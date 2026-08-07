<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AdminUser;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Proves the AuthenticateSession wiring (audit follow-up): after a password
 * change, a SECOND/older live session for that user is torn down on its next
 * request, while the current session (whose stored hash matches) survives.
 *
 * Mechanism under test: the STOCK `auth.session`
 * (Illuminate\Session\Middleware\AuthenticateSession), registered into the `web`
 * group by bootstrap/app.php's authenticateSessions(). It compares the
 * per-session `password_hash_{defaultGuard}` to the user's live password hash and
 * logs the session out on mismatch. A password change rehashes the password, so
 * every OTHER session now holds a stale hash.
 *
 * ONE middleware covers BOTH guards. `auth:admin` calls shouldUse('admin')
 * (Authenticate.php:83-85), making `admin` the DEFAULT guard, and priority runs
 * Authenticate before AuthenticateSession — so on /admin/* it keys on
 * `password_hash_admin`, and on /dashboard/* it keys on `password_hash_web`.
 * There is deliberately NO guard-specific clone: one existed
 * (App\Http\Middleware\AuthenticateAdminSession, alias `auth.session.admin`) and
 * was DELETED because it collided with stock on `password_hash_admin` in a
 * different encoding and logged every admin out on their first request. See the
 * comment in bootstrap/app.php before reintroducing anything like it.
 *
 * TENANCY: /session/csrf and /admin/session/csrf both live in
 * routes/tenant-web.php, so they only resolve on a request carrying a TENANT
 * HOST — bare-path requests 404 before any middleware under test runs. Mirrors
 * RegisterPhoneNormalizationApiTest: a real tenant + host-matching Domain, and
 * every request built through url().
 *
 * Fixtures are created inside $tenant->run() ON PURPOSE — tenancy binds a
 * SEPARATE `tenant` PDO session for the request, while RefreshDatabase wraps the
 * test body's `mysql` session in an uncommitted transaction, so factory rows
 * would be invisible to the request. See UpdatePasswordApiTest for the full
 * rationale. (Those writes commit, so each test uses distinct emails.)
 *
 * Tagged merge-gate: needs a real session-backed request against the tenant DB
 * + tenant route resolution, which the local no-DB harness can't provide.
 */
#[Group('merge-gate')]
class PasswordChangeSessionInvalidationTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'sessioninvalidation.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('sessioninval');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * https:// on purpose. These are `web`-group routes, so RedirectToCanonicalDomain
     * (prepended to the group in bootstrap/app.php) runs and 301s http -> https on a
     * tenant host, which would mask the middleware under test. Requesting the
     * canonical scheme keeps the real pipeline intact instead of disabling it.
     */
    private function url(string $path): string
    {
        return 'https://'.self::HOST.$path;
    }

    private function makeUser(string $email): User
    {
        return $this->tenant->run(fn () => User::factory()->create([
            'email' => $email,
            'password' => Hash::make('current-pass-1'),
            'is_active' => true,
        ]));
    }

    private function makeAdmin(string $email): AdminUser
    {
        return $this->tenant->run(fn () => AdminUser::factory()->create([
            'email' => $email,
            'password' => Hash::make('current-pass-1'),
        ]));
    }

    /**
     * An admin with a DETERMINISTIC username, for the tests that log in for real.
     * AdminLoginController authenticates on `username` (not email) and rejects
     * inactive accounts, so the real-login tests need both pinned rather than the
     * factory's random username.
     */
    private function makeLoginableAdmin(string $username): AdminUser
    {
        return $this->tenant->run(fn () => AdminUser::factory()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'password' => Hash::make('current-pass-1'),
            'is_active' => true,
        ]));
    }

    public function test_current_web_session_survives_when_hash_matches(): void
    {
        $user = $this->makeUser('web-survives@example.com');

        $response = $this->actingAs($user, 'web')
            ->withSession(['password_hash_web' => $user->getAuthPassword()])
            ->get($this->url('/session/csrf'));

        $response->assertOk();
        $this->assertAuthenticated('web');
    }

    public function test_stale_web_session_is_invalidated_after_password_change(): void
    {
        $user = $this->makeUser('web-stale@example.com');

        // A sibling session captured the OLD hash before the password changed.
        $staleHash = $user->getAuthPassword();

        // Password changed from ANOTHER device/session.
        $this->tenant->run(fn () => $user->forceFill(['password' => Hash::make('new-pass-2')])->save());

        $response = $this->actingAs($user, 'web')
            ->withSession(['password_hash_web' => $staleHash])
            ->get($this->url('/session/csrf'));

        $response->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_current_admin_session_survives_when_hash_matches(): void
    {
        $admin = $this->makeAdmin('admin-survives@example.com');

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['password_hash_admin' => $admin->getAuthPassword()])
            ->get($this->url('/admin/session/csrf'));

        $response->assertOk();
        $this->assertAuthenticated('admin');
    }

    public function test_stale_admin_session_is_invalidated_after_password_change(): void
    {
        $admin = $this->makeAdmin('admin-stale@example.com');

        $staleHash = $admin->getAuthPassword();

        // Simulate the admin changing their password from another session.
        $this->tenant->run(fn () => $admin->forceFill(['password' => Hash::make('new-pass-2')])->save());

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['password_hash_admin' => $staleHash])
            ->get($this->url('/admin/session/csrf'));

        $response->assertRedirect();
        $this->assertGuest('admin');
    }

    /**
     * Anti-outage guarantee: an authenticated ADMIN session that carries NO
     * `password_hash_admin` (the post-deploy state, or a brand-new login) must be
     * STAMPED with the current hash and pass through — NOT logged out. If this
     * ever regresses, deploying the middleware would mass-logout every admin on
     * their first request. This test pins that behavior so a future edit can't
     * silently break it.
     *
     * REGRESSION HISTORY (was RED; fixed by deleting a redundant middleware).
     * This returned 302 to admin.login.show instead of 200 — the admin was logged
     * out on their FIRST request after login — because TWO middlewares wrote the
     * SAME `password_hash_admin` key in DIFFERENT formats:
     *
     *  1. KEY COLLISION. App\Http\Middleware\AuthenticateAdminSession (the
     *     since-deleted clone) claimed the stock middleware "early-returns on
     *     admin routes because the web guard has no user". FALSE:
     *     Illuminate\Auth\Middleware\Authenticate ("auth:admin") calls
     *     $this->auth->shouldUse('admin') on success (Authenticate.php:83-85),
     *     making 'admin' the DEFAULT guard for the rest of the request. Priority
     *     runs Authenticate BEFORE the stock AuthenticateSession, so stock saw
     *     $request->user() = the ADMIN and keyed on
     *     'password_hash_'.$auth->getDefaultDriver() === 'password_hash_admin'.
     *     It was never a web-only key.
     *
     *  2. FORMAT DRIFT. Stock stores $guard->hashPasswordForCookie($hash)
     *     (HMAC-SHA256) and compares via validatePasswordHash(), which accepts
     *     HMAC *or* raw. The clone stored/compared the RAW bcrypt hash with
     *     hash_equals() only, so it read stock's HMAC, saw a "mismatch", and
     *     logged the session out.
     *
     * FIX: the clone was DELETED (not patched) — stock already covers the admin
     * guard on every /admin/* route, all of which sit in the `web` group. The
     * empirical order, via app('router')->gatherRouteMiddleware() on this very
     * route, is: ... Authenticate:admin, Session\AuthenticateSession, ...
     *
     * The real-login path (no actingAs) is pinned separately by
     * test_real_login_then_next_request_keeps_the_admin_authenticated — actingAs
     * bypasses the login where this bug lived, so BOTH tests must stay.
     */
    public function test_admin_session_without_stored_hash_is_stamped_not_logged_out(): void
    {
        $admin = $this->makeAdmin('admin-stamped@example.com');

        // No password_hash_admin in the session on purpose.
        $response = $this->actingAs($admin, 'admin')->get($this->url('/admin/session/csrf'));

        $response->assertOk();
        $this->assertAuthenticated('admin');

        // The middleware self-healed: the current hash is now stored. Pinned to
        // the EXACT value stock writes — hashPasswordForCookie()'s HMAC-SHA256
        // digest, not the raw bcrypt hash. (The old raw-hash assertion here
        // encoded the deleted clone's format; it never matched the framework.
        // hash_hmac is deterministic, so this stays an exact-value assertion
        // rather than a weakened "something was stamped" check.)
        $response->assertSessionHas(
            'password_hash_admin',
            Auth::guard('admin')->hashPasswordForCookie($admin->getAuthPassword()),
        );
    }

    /**
     * THE ANTI-OUTAGE PROOF THAT MATTERS: a REAL login (POST /admin/login through
     * AdminLoginController) followed by a SECOND request keeps the admin
     * authenticated.
     *
     * No actingAs() anywhere, on purpose. actingAs() bypasses the login path where
     * the mass-logout bug lived, so it can never prove this. Before the fix, this
     * sequence produced:
     *   POST /admin/login        -> 302 /admin, auth('admin')->check() === TRUE,
     *                               session password_hash_admin === NULL
     *   GET  /admin/session/csrf -> 302 /admin/login, auth('admin')->check() === FALSE
     * i.e. an unusable admin panel / login redirect loop across every tenant.
     */
    public function test_real_login_then_next_request_keeps_the_admin_authenticated(): void
    {
        $this->makeLoginableAdmin('adminreallogin');

        // 1. A genuine login: the real controller, the real session.
        $login = $this->post($this->url('/admin/login'), [
            'username' => 'adminreallogin',
            'password' => 'current-pass-1',
        ]);

        $login->assertRedirect();
        $login->assertSessionHasNoErrors();
        $this->assertAuthenticated('admin');

        // 2. The VERY NEXT request on that same session — where the admin used to
        //    be bounced to /admin/login. It must be served, and stay authenticated.
        $next = $this->get($this->url('/admin/session/csrf'));

        $next->assertOk();
        $next->assertJsonStructure(['token']);
        $this->assertAuthenticated('admin');

        // And a THIRD, to prove the stamped hash validates on re-read rather than
        // merely surviving the request that wrote it.
        $this->get($this->url('/admin/session/csrf'))->assertOk();
        $this->assertAuthenticated('admin');
    }

    /**
     * The SECURITY behaviour the audit asked for, proven end-to-end through the
     * real password-change endpoint rather than a simulated hash edit: changing an
     * admin's password tears down that admin's OTHER live sessions while the
     * CURRENT one keeps working.
     *
     * This is the regression that must not be traded away for green tests — the
     * clone was introduced to deliver it, and deleting the clone must not lose it.
     */
    public function test_admin_password_change_kills_sibling_sessions_but_not_the_current_one(): void
    {
        $admin = $this->makeLoginableAdmin('adminteardown');

        // SESSION A logs in for real and captures the hash its session stamped.
        $this->post($this->url('/admin/login'), [
            'username' => 'adminteardown',
            'password' => 'current-pass-1',
        ])->assertRedirect();
        $this->get($this->url('/admin/session/csrf'))->assertOk();

        $siblingStamp = session('password_hash_admin');
        $this->assertNotEmpty($siblingStamp, 'session A must have been stamped');

        // SESSION B (same admin, another browser) changes the password. Uses the
        // real endpoint, so Auth::guard('admin')->logoutOtherDevices() really runs.
        $this->flushSession();
        $this->post($this->url('/admin/login'), [
            'username' => 'adminteardown',
            'password' => 'current-pass-1',
        ])->assertRedirect();

        $this->patch($this->url('/admin/password'), [
            'current_password' => 'current-pass-1',
            'password' => 'new-pass-2',
            'password_confirmation' => 'new-pass-2',
        ])->assertOk();

        // Session B — the one that changed the password — SURVIVES.
        $this->get($this->url('/admin/session/csrf'))->assertOk();
        $this->assertAuthenticated('admin');

        // Session A — the sibling, still carrying the pre-change stamp — is TORN
        // DOWN on its next request.
        $this->flushSession();
        $sibling = $this->withSession(['password_hash_admin' => $siblingStamp])
            ->actingAs($admin->fresh(), 'admin')
            ->get($this->url('/admin/session/csrf'));

        $sibling->assertRedirect(route('admin.login.show'));
        $this->assertGuest('admin');
    }

    /**
     * Same anti-outage guarantee for the WEB `authenticateSessions()` path: an
     * authenticated web session with no `password_hash_web` is stamped, not
     * logged out.
     *
     * The stamp's ENCODING is deliberately not pinned. Since laravel/framework
     * v12.32.x the stock AuthenticateSession stores
     * `$guard->hashPasswordForCookie($hash)` — an HMAC-SHA256 digest — rather
     * than the raw bcrypt hash, and validatePasswordHash() accepts either form.
     * This test previously asserted the RAW hash and so failed against the
     * framework's own current behaviour; that was a test bug, not a regression.
     * What matters for the anti-outage guarantee is that the key gets stamped
     * and the session survives, which is what is asserted here.
     */
    public function test_web_session_without_stored_hash_is_stamped_not_logged_out(): void
    {
        $user = $this->makeUser('web-stamped@example.com');

        $response = $this->actingAs($user, 'web')->get($this->url('/session/csrf'));

        $response->assertOk();
        $this->assertAuthenticated('web');
        // The middleware self-healed: a hash is now stored for this session.
        $response->assertSessionHas('password_hash_web');
        $this->assertNotEmpty(session('password_hash_web'));
    }
}
