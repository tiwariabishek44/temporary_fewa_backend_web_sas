<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression suite for the null-email web-login break introduced by making
 * email optional on admin member-create (Task 14).
 *
 * The bug: UserLoginController resolved the user correctly by phone, then
 * authenticated with Auth::attempt(['email' => $user->email, ...]). When
 * $user->email is NULL, `where('email', null)` compiles to `WHERE email IS
 * NULL` and the web provider returns the FIRST null-email row — not the
 * phone-resolved user. Consequences once email-less members exist: every
 * null-email member except the lowest-id one is locked out, and any null-email
 * member's phone + a password matching the "first" null-email account logs the
 * caller in AS that first account (identity confusion). The fix authenticates
 * the already-resolved user by primary key: Auth::attempt(['id' => $user->id]).
 *
 * These are real HTTP round-trips through the tenant `/login` route. The
 * tenancy domain-resolution middleware is bypassed (same pattern as
 * AdminCreateRoutesTest) because the test host is a central domain and the
 * tenant DB is already the fixed test connection — leaving the FULL login
 * controller + web SessionGuard + EloquentUserProvider path under test.
 */
class NullEmailPhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    /**
     * Two members with NULL email; member A is created FIRST (lowest id — the
     * row `WHERE email IS NULL` returns). A logging in by A's OWN phone +
     * password must authenticate A.
     */
    public function test_first_null_email_member_logs_in_as_itself_by_phone(): void
    {
        $memberA = $this->makeNullEmailMember('9800000001', 'passwordA');
        $this->makeNullEmailMember('9800000002', 'passwordB');

        $this->post('/login', ['email' => '9800000001', 'password' => 'passwordA'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($memberA, 'web');
    }

    /**
     * NEGATIVE CONTROL — null-email lockout. Member B is the SECOND null-email
     * row (higher id). B logging in by B's OWN phone + password must
     * authenticate B, not A. Under the old ['email' => $user->email] credential,
     * the null email resolves the provider to A, Hash::check('passwordB', A's
     * hash) fails, and the login is REJECTED — B is locked out. Fails on the old
     * code, passes on the id-keyed fix.
     */
    public function test_second_null_email_member_logs_in_as_itself_not_the_first(): void
    {
        $this->makeNullEmailMember('9800000001', 'passwordA');
        $memberB = $this->makeNullEmailMember('9800000002', 'passwordB');

        $this->post('/login', ['email' => '9800000002', 'password' => 'passwordB'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($memberB, 'web');
    }

    /**
     * NEGATIVE CONTROL — identity-confusion primitive. Posting member B's phone
     * with member A's password must FAIL, never cross-authenticate as A. Under
     * the old ['email' => $user->email] credential the null email resolves to A
     * (first null-email row) and Hash::check('passwordA', A's hash) SUCCEEDS →
     * the caller is logged in AS member A using B's phone. The id-keyed fix
     * authenticates ['id' => B.id], so A's password never matches B.
     */
    public function test_null_email_members_do_not_cross_authenticate(): void
    {
        $memberA = $this->makeNullEmailMember('9800000001', 'passwordA');
        $this->makeNullEmailMember('9800000002', 'passwordB');

        // B's phone, A's password — wrong for B.
        $this->from('/login')->post('/login', ['email' => '9800000002', 'password' => 'passwordA'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        // Not authenticated at all — and specifically NOT logged in as member A.
        $this->assertGuest('web');
        $this->assertFalse(
            auth('web')->check() && auth('web')->id() === $memberA->id,
            'A null-email member must never be cross-authenticated via another member\'s phone.'
        );
    }

    private function makeNullEmailMember(string $phone, string $password): User
    {
        return User::factory()->create([
            'email' => null,
            'phone' => $phone,
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
    }
}
