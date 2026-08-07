<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V2\Auth;

use App\Models\Domain;
use App\Models\RefreshToken;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PDO;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Access + refresh token rotation (POST /api/v2/auth/refresh).
 *
 * v2 IS AUTH-ONLY: the bearer checks here deliberately call the EXISTING
 * /api/v1/me/profile and /api/v1/me/password routes with a v2-issued access
 * token. That is the design under test — a v2 access token is an ordinary
 * Sanctum bearer, so v2 clients keep using the v1 resource surface unchanged,
 * and a v1 password change still revokes v2 refresh families.
 *
 * TENANCY: the auth endpoints live in routes/tenant-api.php, so they only
 * resolve on a request carrying a TENANT HOST. Fixtures + read-backs run inside
 * $tenant->run() so they land on the SAME tenant PDO session the HTTP request
 * uses (RefreshDatabase wraps only the 'mysql'/'central' sessions, so tenant
 * writes commit — each test therefore uses distinct emails). Mirrors the
 * UpdatePasswordApiTest harness exactly.
 *
 * A REAL login round-trip mints the pairs (not Sanctum::actingAs, whose
 * TransientToken has a null id) so the persisted personal_access_tokens +
 * refresh_tokens rows are genuinely exercised. Carbon::setTestNow() drives the
 * grace / sliding-expiry / 90-day-family-cap cases.
 */
class RefreshTokenApiTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'refreshtok.example.org';

    private const HOST_B = 'refreshtokb.example.org';

    private Tenant $tenant;

    private ?Tenant $tenantB = null;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('refreshtok');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function url(string $path, string $host = self::HOST): string
    {
        return 'http://'.$host.$path;
    }

    /** Create an active user in the tenant DB, returning its id. */
    private function makeUser(string $email, string $password = 'password'): int
    {
        return $this->tenant->run(function () use ($email, $password): int {
            return User::factory()->create([
                'email' => $email,
                'password' => Hash::make($password),
            ])->id;
        });
    }

    /**
     * Log in over HTTP and return the decoded `data` envelope (access_token,
     * refresh_token, token_type, expires_in, refresh_expires_in, user).
     *
     * @return array<string, mixed>
     */
    private function login(string $email, string $password = 'password', string $device = 'device-a'): array
    {
        $response = $this->postJson($this->url('/api/v2/auth/login'), [
            'email' => $email,
            'password' => $password,
            'device_name' => $device,
        ]);

        $response->assertOk();

        return $response->json('data');
    }

    private function refresh(string $refreshToken, string $host = self::HOST): TestResponse
    {
        return $this->postJson($this->url('/api/v2/auth/refresh', $host), [
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * Hit an auth:sanctum endpoint with a bearer to prove it is (in)valid.
     *
     * forgetGuards()/tenancy()->end() first: the Laravel test client reuses one
     * app instance across in-process requests, so the auth manager caches a
     * resolved user and stancl keeps the previous tenant's connection bound. A
     * REAL client (a fresh process/request per call) never sees that state; we
     * reset it here so a stale cached user can't mask a revoked token.
     */
    private function callWithAccessToken(string $accessToken): TestResponse
    {
        $this->app['auth']->forgetGuards();
        tenancy()->end();

        return $this->withHeader('Authorization', 'Bearer '.$accessToken)
            ->getJson($this->url('/api/v1/me/profile'));
    }

    /** The Sanctum PAT id embedded in a plaintext access token (`{id}|{secret}`). */
    private function accessTokenId(string $accessToken): int
    {
        return (int) explode('|', $accessToken, 2)[0];
    }

    private function personalAccessTokenExists(int $id): bool
    {
        return $this->tenant->run(fn (): bool => \Laravel\Sanctum\PersonalAccessToken::query()->whereKey($id)->exists());
    }

    /** Total refresh_tokens rows — proves a call did (or did not) rotate. */
    private function refreshTokenCount(): int
    {
        return $this->tenant->run(fn (): int => RefreshToken::query()->count());
    }

    /** The family a given refresh plaintext belongs to. */
    private function familyIdOf(string $refreshPlaintext): string
    {
        return $this->tenant->run(fn (): string => (string) RefreshToken::query()
            ->where('token_hash', hash('sha256', $refreshPlaintext))
            ->value('family_id'));
    }

    /** @return array{rows: int, unrevoked: int, liveAccessTokens: int} */
    private function familyState(string $familyId): array
    {
        return $this->tenant->run(function () use ($familyId): array {
            $rows = RefreshToken::query()->where('family_id', $familyId)->get();

            return [
                'rows' => $rows->count(),
                'unrevoked' => $rows->whereNull('revoked_at')->count(),
                'liveAccessTokens' => \Laravel\Sanctum\PersonalAccessToken::query()
                    ->whereIn('id', $rows->pluck('access_token_id')->filter()->all())
                    ->count(),
            ];
        });
    }

    /** Craft a refresh_tokens row directly (for the expiry / family-cap cases). */
    private function insertRefreshToken(int $userId, string $plaintext, array $overrides = []): void
    {
        $this->tenant->run(function () use ($userId, $plaintext, $overrides): void {
            RefreshToken::create(array_merge([
                'user_id' => $userId,
                'family_id' => (string) Str::uuid(),
                'token_hash' => hash('sha256', $plaintext),
                'device_name' => 'device-a',
                'expires_at' => now()->addDays(30),
                'family_expires_at' => now()->addDays(90),
            ], $overrides));
        });
    }

    // ── 1. Login returns both tokens + correct lifetimes ─────────────────────

    public function test_login_returns_access_and_refresh_tokens_with_lifetimes(): void
    {
        $this->makeUser('login-pair@example.com');

        $response = $this->postJson($this->url('/api/v2/auth/login'), [
            'email' => 'login-pair@example.com',
            'password' => 'password',
            'device_name' => 'pixel',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => [
                'access_token', 'refresh_token', 'token_type', 'expires_in', 'refresh_expires_in', 'user',
            ]])
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', (int) config('tokens.access_ttl_minutes') * 60)
            ->assertJsonPath('data.refresh_expires_in', (int) config('tokens.refresh_ttl_days') * 86400);

        // 1h access, 30d refresh with the shipped defaults.
        $this->assertSame(3600, $response->json('data.expires_in'));
        $this->assertSame(2592000, $response->json('data.refresh_expires_in'));

        // The legacy flat `token` key is gone (no dual-emit).
        $this->assertNull($response->json('data.token'));
        $this->assertNotEmpty($response->json('data.access_token'));
        $this->assertNotEmpty($response->json('data.refresh_token'));
    }

    // ── 2. Refresh returns a NEW access AND a NEW refresh ────────────────────

    public function test_refresh_rotates_both_tokens(): void
    {
        $this->makeUser('rotate@example.com');
        $pair = $this->login('rotate@example.com');

        $response = $this->refresh($pair['refresh_token']);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertNotSame($pair['access_token'], $response->json('data.access_token'), 'access token must rotate');
        $this->assertNotSame($pair['refresh_token'], $response->json('data.refresh_token'), 'refresh token must rotate');
    }

    // ── 3. Old access token dies immediately after rotation ──────────────────

    public function test_old_access_token_is_dead_after_rotation(): void
    {
        $this->makeUser('old-access@example.com');
        $pair = $this->login('old-access@example.com');
        $oldAccessId = $this->accessTokenId($pair['access_token']);

        // Sanity: the original access token exists + works before rotation.
        $this->assertTrue($this->personalAccessTokenExists($oldAccessId));
        $this->callWithAccessToken($pair['access_token'])->assertOk();

        $rotated = $this->refresh($pair['refresh_token'])->assertOk();

        // Authoritative: the old access token ROW is gone (deleted on rotation).
        $this->assertFalse($this->personalAccessTokenExists($oldAccessId), 'old access token must be deleted on rotation');

        // And it no longer authenticates, while the freshly minted one does.
        $this->callWithAccessToken($pair['access_token'])->assertUnauthorized();
        $this->callWithAccessToken($rotated->json('data.access_token'))->assertOk();
    }

    // ── 4. Replay within grace returns the IDENTICAL pair ────────────────────

    public function test_replay_within_grace_returns_identical_pair(): void
    {
        $this->makeUser('grace@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 10:00:00'));
        $pair = $this->login('grace@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 10:05:00'));
        $first = $this->refresh($pair['refresh_token'])->assertOk()->json('data');

        $rowsAfterFirst = $this->refreshTokenCount();

        // Same old refresh token, replayed 30s later (grace = 60s).
        Carbon::setTestNow(Carbon::parse('2026-07-19 10:05:30'));
        $second = $this->refresh($pair['refresh_token'])->assertOk()->json('data');

        $this->assertSame($first['access_token'], $second['access_token'], 'grace replay must return the same access token');
        $this->assertSame($first['refresh_token'], $second['refresh_token'], 'grace replay must return the same refresh token');

        // A replay must REPLAY, not rotate again. Without this, an
        // implementation that quietly minted a second pair and happened to
        // return the stored one would still pass the equality checks above.
        $this->assertSame(
            $rowsAfterFirst,
            $this->refreshTokenCount(),
            'grace replay must not create another refresh_tokens row'
        );
    }

    // ── 5. Replay after grace = reuse → family revoked ───────────────────────

    public function test_replay_after_grace_is_reuse_and_revokes_family(): void
    {
        $this->makeUser('reuse@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 10:00:00'));
        $pair = $this->login('reuse@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 10:05:00'));
        $rotated = $this->refresh($pair['refresh_token'])->assertOk()->json('data');
        $familyId = $this->familyIdOf($rotated['refresh_token']);
        $liveAccessId = $this->accessTokenId($rotated['access_token']);

        // Replay the consumed token 120s later (> grace 60s) → reuse detected.
        Carbon::setTestNow(Carbon::parse('2026-07-19 10:07:00'));
        $this->refresh($pair['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'REFRESH_TOKEN_REUSED');

        // The whole family is dead: even the newest (legit) refresh now fails.
        $this->refresh($rotated['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');

        // Revoking a family must also tear down its LIVE BEARERS. Asserting only
        // that the refresh token died would leave a compromised session holding a
        // working access token for the rest of its hour.
        $this->assertFalse(
            $this->personalAccessTokenExists($liveAccessId),
            'reuse detection must delete the family\'s live access tokens'
        );

        $state = $this->familyState($familyId);
        $this->assertSame(0, $state['unrevoked'], 'every row in the family must be revoked');
        $this->assertSame(0, $state['liveAccessTokens'], 'no access token from the family may survive');
    }

    // ── 6. Expired refresh token ─────────────────────────────────────────────

    public function test_expired_refresh_token_is_rejected(): void
    {
        $userId = $this->makeUser('expired@example.com');

        $plaintext = Str::random(64);
        $this->insertRefreshToken($userId, $plaintext, [
            'expires_at' => now()->subDay(),          // past its own sliding TTL
            'family_expires_at' => now()->addDays(60), // family still alive
        ]);

        $this->refresh($plaintext)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'REFRESH_TOKEN_EXPIRED');
    }

    // ── 7. Family past its 90-day absolute cap ───────────────────────────────

    public function test_family_past_absolute_cap_is_session_expired(): void
    {
        $userId = $this->makeUser('familycap@example.com');

        $plaintext = Str::random(64);
        // Token itself is NOT expired, but the family's 90d cap has passed.
        $this->insertRefreshToken($userId, $plaintext, [
            'expires_at' => now()->addDays(10),
            'family_expires_at' => now()->subDay(),
        ]);

        $this->refresh($plaintext)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'SESSION_EXPIRED');
    }

    // ── 8. Logout kills the family ───────────────────────────────────────────

    public function test_logout_revokes_the_family(): void
    {
        $this->makeUser('logout@example.com');
        $pair = $this->login('logout@example.com');

        $this->withHeader('Authorization', 'Bearer '.$pair['access_token'])
            ->postJson($this->url('/api/v2/auth/logout'))
            ->assertOk()
            ->assertJsonPath('data.revoked', true);

        $this->refresh($pair['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
    }

    // ── 9. Password change revokes every family across devices ───────────────

    public function test_password_change_revokes_all_families(): void
    {
        $this->makeUser('pwchange@example.com', 'old-pass-1');
        $deviceA = $this->login('pwchange@example.com', 'old-pass-1', 'device-a');
        $deviceB = $this->login('pwchange@example.com', 'old-pass-1', 'device-b');

        $this->withHeader('Authorization', 'Bearer '.$deviceA['access_token'])
            ->patchJson($this->url('/api/v1/me/password'), [
                'current_password' => 'old-pass-1',
                'new_password' => 'brand-new-pass-9',
                'new_password_confirmation' => 'brand-new-pass-9',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', true);

        // Both devices' refresh tokens are dead.
        $this->refresh($deviceA['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
        $this->refresh($deviceB['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
    }

    // ── 10. Inactive user cannot refresh ─────────────────────────────────────

    public function test_inactive_user_cannot_refresh(): void
    {
        $userId = $this->makeUser('inactive@example.com');
        $pair = $this->login('inactive@example.com');

        // Deactivate AFTER login (is_active is not fillable → forceFill).
        $this->tenant->run(function () use ($userId): void {
            User::query()->findOrFail($userId)->forceFill(['is_active' => false])->save();
        });

        $this->refresh($pair['refresh_token'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    // ── 11. Same-token double submit within grace does NOT revoke ────────────

    /**
     * NOTE ON NAMING: this is a SEQUENTIAL double-submit, not a concurrent one.
     * Laravel's test client is in-process and single-threaded, so it cannot
     * interleave two rotations of the same token; the `lockForUpdate()` re-read
     * branch in RefreshTokenService::rotate() is therefore NOT executed by this
     * test (nor by any test in this file — see
     * test_revoking_a_family_leaves_no_usable_member for the invariant that
     * branch defends, asserted at the data layer instead).
     *
     * What this DOES prove is the user-visible contract for the common real
     * case: a retried/duplicated request inside the grace window is idempotent
     * and must not burn the session.
     */
    public function test_sequential_double_submit_within_grace_keeps_family_alive(): void
    {
        $this->makeUser('concurrent@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 12:00:00'));
        $pair = $this->login('concurrent@example.com');

        // Two refreshes of the SAME token, both inside the grace window
        // (simulating a concurrent double-submit). The 2nd is absorbed by grace.
        Carbon::setTestNow(Carbon::parse('2026-07-19 12:01:00'));
        $first = $this->refresh($pair['refresh_token'])->assertOk()->json('data');

        Carbon::setTestNow(Carbon::parse('2026-07-19 12:01:10'));
        $second = $this->refresh($pair['refresh_token'])->assertOk()->json('data');

        $this->assertSame($first['refresh_token'], $second['refresh_token'], 'grace must return the identical pair');

        // Family is still alive: the rotated refresh token can rotate again.
        Carbon::setTestNow(Carbon::parse('2026-07-19 12:02:00'));
        $this->refresh($first['refresh_token'])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer');
    }

    // ── 13. Revoking a family leaves no usable member (review finding #1) ────

    /**
     * The invariant the locked re-read in rotate() and the locking read in
     * revokeFamily() exist to guarantee: once a family is revoked, NOTHING in it
     * is usable — no unrevoked row, and no surviving access token. A rotation
     * racing the revocation must not be able to leave a live successor behind.
     *
     * True interleaving isn't reachable from this in-process harness, so this
     * asserts the post-condition over a MULTI-GENERATION family (three rows,
     * each with its own minted access token) rather than the race itself.
     */
    public function test_revoking_a_family_leaves_no_usable_member(): void
    {
        $this->makeUser('familyrevoke@example.com');
        $pair1 = $this->login('familyrevoke@example.com');

        // Grow the family to three generations so the sweep has to catch
        // descendants, not just the row it was handed.
        $pair2 = $this->refresh($pair1['refresh_token'])->assertOk()->json('data');
        $pair3 = $this->refresh($pair2['refresh_token'])->assertOk()->json('data');

        $familyId = $this->familyIdOf($pair3['refresh_token']);
        $this->assertSame(3, $this->familyState($familyId)['rows']);

        // Revoke via logout (version-agnostic path).
        $this->withHeader('Authorization', 'Bearer '.$pair3['access_token'])
            ->postJson($this->url('/api/v2/auth/logout'))
            ->assertOk();

        $state = $this->familyState($familyId);
        $this->assertSame(3, $state['rows'], 'no row should be deleted, only revoked');
        $this->assertSame(0, $state['unrevoked'], 'every member of a revoked family must carry revoked_at');
        $this->assertSame(0, $state['liveAccessTokens'], 'a revoked family must leave no live bearer');

        // And every generation's refresh token is refused.
        foreach ([$pair1, $pair2, $pair3] as $pair) {
            $this->refresh($pair['refresh_token'])
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
        }
    }

    // ── 14. Stale grace payload must not hand back a dead token (finding #2) ─

    /**
     * R1 is consumed, storing {A2,R2} for grace replay. When R2 itself rotates,
     * A2 is deleted — so R1's stored pair is now a DEAD credential.
     *
     * Returning it with HTTP 200 (the old behaviour) made a client overwrite its
     * good session with a dead bearer, 401, then "recover" by refreshing the
     * already-consumed R2 — which is outside ITS grace by then, so reuse
     * detection fired and hard-logged-out every device, with no attacker
     * present. The replay must instead be a clean 401 that leaves the family
     * ALIVE, so the client's real session keeps working.
     */
    public function test_stale_grace_payload_is_refused_without_killing_the_family(): void
    {
        $this->makeUser('stalegrace@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 14:00:00'));
        $pair1 = $this->login('stalegrace@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 14:00:10'));
        $pair2 = $this->refresh($pair1['refresh_token'])->assertOk()->json('data');
        $deadAccessId = $this->accessTokenId($pair2['access_token']);

        // R2 rotates 10s later — this deletes A2, the token stored in R1's payload.
        Carbon::setTestNow(Carbon::parse('2026-07-19 14:00:20'));
        $pair3 = $this->refresh($pair2['refresh_token'])->assertOk()->json('data');
        $this->assertFalse($this->personalAccessTokenExists($deadAccessId), 'A2 should be gone once R2 rotated');

        // Replay R1 at +30s — still inside R1's own 60s grace window.
        Carbon::setTestNow(Carbon::parse('2026-07-19 14:00:40'));
        $replay = $this->refresh($pair1['refresh_token']);

        // SUPERSEDED, not INVALID_REFRESH_TOKEN: this is a benign late duplicate
        // and the documented client reaction to the generic code is to wipe
        // tokens — which would log out a user whose session is perfectly fine.
        $replay->assertUnauthorized()->assertJsonPath('error.code', 'REFRESH_TOKEN_SUPERSEDED');
        $this->assertNull($replay->json('data'), 'a stale grace replay must never return a token pair');

        // The decisive part: the live session is untouched.
        $familyId = $this->familyIdOf($pair3['refresh_token']);
        $this->assertGreaterThan(0, $this->familyState($familyId)['unrevoked'], 'family must stay alive');
        $this->callWithAccessToken($pair3['access_token'])->assertOk();
        $this->refresh($pair3['refresh_token'])->assertOk();
    }

    // ── 15. Grace replay still honours account state (review finding #5) ─────

    public function test_grace_replay_is_refused_for_a_deactivated_account(): void
    {
        $userId = $this->makeUser('gracedeactivated@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 16:00:00'));
        $pair = $this->login('gracedeactivated@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 16:00:10'));
        $this->refresh($pair['refresh_token'])->assertOk();

        $this->tenant->run(function () use ($userId): void {
            User::query()->findOrFail($userId)->forceFill(['is_active' => false])->save();
        });

        // Inside the grace window, but the account is gone: being early must not
        // be a way around the account-state gate.
        Carbon::setTestNow(Carbon::parse('2026-07-19 16:00:30'));
        $this->refresh($pair['refresh_token'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    // ── 16. Genuine lock contention (review finding: deadlock regression) ────

    /**
     * REAL two-connection concurrency, not a sequential stand-in.
     *
     * A SECOND, independent PDO connection holds exactly the locks
     * revokeFamily() takes (`WHERE family_id = ? FOR UPDATE`) while an HTTP
     * refresh tries to rotate a row in that family. rotate() locks by PRIMARY
     * KEY and then INSERTs a successor (needing an insert-intention lock in the
     * family_id gap), so the two acquire locks in OPPOSITE orders — the
     * lock-order inversion that made revokeFamily's added locking read
     * deadlock-prone under REPEATABLE READ.
     *
     * The contract asserted here: contention NEVER surfaces as a 500, and never
     * hangs. It resolves to a 503 saying "retry" — deliberately not a 401, since
     * the refresh token is still perfectly valid and a 401 would make the client
     * wipe a healthy session.
     *
     * SCOPE, stated precisely (an earlier version of this docblock overclaimed):
     *  - This is a lock WAIT, not a true deadlock cycle. The holder never asks
     *    for anything the rotation holds, so InnoDB reports 1205 (lock wait
     *    timeout), not 1213. The CONTENTION is real; the circular wait is not.
     *  - The 503 assertion alone does NOT prove the retry: with attempts = 1 the
     *    same QueryException is still caught by withConcurrencyGuard() and still
     *    becomes a 503. It guards the guard, not TRANSACTION_ATTEMPTS.
     *  - The retry is therefore asserted SEPARATELY, by counting transaction
     *    starts: one per attempt, so > 1 proves the rotation was re-run.
     */
    public function test_rotation_under_a_concurrent_family_lock_never_500s(): void
    {
        $this->makeUser('lockcontention@example.com');
        $pair1 = $this->login('lockcontention@example.com');

        // A family needs >= 2 rows for the inversion to be reachable at all.
        $pair2 = $this->refresh($pair1['refresh_token'])->assertOk()->json('data');
        $familyId = $this->familyIdOf($pair2['refresh_token']);

        $holder = null;

        try {
            $this->setTenantLockWaitTimeout(2);

            $holder = $this->openSecondConnection();
            $holder->beginTransaction();
            $held = $holder->prepare('SELECT id FROM refresh_tokens WHERE family_id = ? FOR UPDATE');
            $held->execute([$familyId]);
            $this->assertNotEmpty($held->fetchAll(), 'the second connection must really hold row locks');

            // One TransactionBeginning per attempt: 1 without retries, 3 with.
            $attempts = 0;
            Event::listen(TransactionBeginning::class, function () use (&$attempts): void {
                $attempts++;
            });

            $response = $this->refresh($pair2['refresh_token']);

            $this->assertNotSame(
                500,
                $response->getStatusCode(),
                'database contention must never reach the client as a 500'
            );
            $response->assertStatus(503)->assertJsonPath('error.code', 'REFRESH_TEMPORARILY_UNAVAILABLE');

            // THE retry guard. Drop TRANSACTION_ATTEMPTS and this is 1.
            $this->assertGreaterThan(
                1,
                $attempts,
                'the contended rotation must be RETRIED, not attempted once'
            );
        } finally {
            $holder?->rollBack();
            $this->setTenantLockWaitTimeout(50);
        }

        // With the lock released the SAME token still rotates: the contended
        // attempt consumed nothing and corrupted nothing.
        $this->refresh($pair2['refresh_token'])->assertOk();
    }

    // ── 17. Reuse verdict survives a failing revocation (review finding) ─────

    /**
     * A database failure inside revokeFamily() must NOT swallow the reuse
     * verdict.
     *
     * Previously the reuse branch sat outside the concurrency guard and revoked
     * BEFORE auditing, so contention there escaped as an unhandled 500 with
     * recordRefreshReuse() and `throw reused()` both skipped — the attack went
     * unlogged and the caller got a 500 instead of a 401. The audit now runs
     * first and revocation is best-effort relative to the verdict.
     *
     * Here a second connection holds the family's locks so revocation cannot
     * succeed, and the response must STILL be 401 REFRESH_TOKEN_REUSED — not a
     * 500, and not the 503 that transient contention earns elsewhere, because
     * the reuse determination itself is certain.
     */
    public function test_reuse_verdict_survives_a_failing_family_revocation(): void
    {
        $this->makeUser('reuselocked@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 18:00:00'));
        $pair1 = $this->login('reuselocked@example.com');

        Carbon::setTestNow(Carbon::parse('2026-07-19 18:00:10'));
        $pair2 = $this->refresh($pair1['refresh_token'])->assertOk()->json('data');
        $familyId = $this->familyIdOf($pair2['refresh_token']);

        $holder = null;

        try {
            $this->setTenantLockWaitTimeout(2);

            $holder = $this->openSecondConnection();
            $holder->beginTransaction();
            $held = $holder->prepare('SELECT id FROM refresh_tokens WHERE family_id = ? FOR UPDATE');
            $held->execute([$familyId]);
            $this->assertNotEmpty($held->fetchAll(), 'the second connection must really hold row locks');

            // Replay the consumed token well outside its grace window.
            Carbon::setTestNow(Carbon::parse('2026-07-19 18:05:00'));
            $response = $this->refresh($pair1['refresh_token']);

            $this->assertNotSame(500, $response->getStatusCode(), 'a failing revocation must not become a 500');
            $response->assertUnauthorized()->assertJsonPath('error.code', 'REFRESH_TOKEN_REUSED');
        } finally {
            $holder?->rollBack();
            $this->setTenantLockWaitTimeout(50);
        }
    }

    /** An independent PDO connection to the tenant database. */
    private function openSecondConnection(): PDO
    {
        $config = config('database.connections.mysql');

        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']),
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 2');

        return $pdo;
    }

    /**
     * Keep the blocked rotation from waiting the 50s default on each of its
     * retries.
     *
     * SESSION scope only. An earlier version used SET GLOBAL, which needs
     * SUPER / SYSTEM_VARIABLES_ADMIN — on an isolated test-DB container whose
     * user lacks it the test would ERROR rather than fail, an opaque signal for
     * whoever hits it next. It also clobbered the server default for every other
     * connection and "restored" a hardcoded 50 rather than the original value.
     * The tenant connection persists across in-process requests, so setting the
     * session here reaches the HTTP request that follows.
     */
    private function setTenantLockWaitTimeout(int $seconds): void
    {
        $this->tenant->run(function () use ($seconds): void {
            DB::statement("SET SESSION innodb_lock_wait_timeout = {$seconds}");
        });
    }

    // ── 12. A tenant-A refresh token cannot resolve in tenant B ──────────────

    public function test_refresh_token_is_scoped_to_its_tenant(): void
    {
        $this->makeUser('scoped@example.com');
        $pair = $this->login('scoped@example.com');

        // Sanity: it works against its OWN tenant host.
        $this->refresh($pair['refresh_token'], self::HOST)->assertOk();

        $this->provisionSecondTenant();

        // Authoritative: the token genuinely does not exist in tenant B's DB.
        $tokenInB = $this->runInSecondTenant(
            fn (): bool => RefreshToken::query()->where('token_hash', hash('sha256', $pair['refresh_token']))->exists()
        );
        $this->assertFalse($tokenInB, 'tenant-A refresh token must not exist in tenant B');

        // End tenancy so the HOST_B request re-initializes to tenant B's DB
        // instead of reusing tenant A's still-bound connection (a test-harness
        // artifact — a real per-request process never carries this over).
        $this->app['auth']->forgetGuards();
        tenancy()->end();

        // The SAME refresh token, posted to a DIFFERENT tenant's host, must not
        // resolve — refresh_tokens is a per-tenant-DB table.
        $this->refresh($pair['refresh_token'], self::HOST_B)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
    }

    /**
     * Provision a genuinely SEPARATE second tenant (own physical DB + host) so
     * cross-tenant isolation is proven at the database layer, not just via
     * distinct central rows (createTestTenant points every tenant at the same
     * physical DB, which could NOT prove per-DB scoping).
     */
    private function provisionSecondTenant(): void
    {
        $mysqlDb = (string) config('database.connections.mysql.database');
        $dbB = $mysqlDb.'_b';

        DB::connection('central')->statement(
            "CREATE DATABASE IF NOT EXISTS `{$dbB}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        config(['database.connections.tenant_b' => array_merge(
            config('database.connections.mysql'),
            ['database' => $dbB],
        )]);
        DB::purge('tenant_b');

        Artisan::call('migrate:fresh', [
            '--database' => 'tenant_b',
            '--path' => 'database/migrations/tenant',
            '--realpath' => false,
            '--schema-path' => database_path('schema/tenant-schema.sql'),
            '--force' => true,
        ]);

        $tenantB = Tenant::create([
            'id' => 'refreshtokb',
            'name' => 'Refreshtokb',
            'slug' => 'refreshtokb',
            'admin_email' => 'admin@refreshtokb.test',
            'admin_name' => 'Test Admin',
            'sector_id' => $this->tenant->sector_id,
            'status' => 'active',
        ]);
        $tenantB->setInternal('db_name', $dbB);
        $tenantB->save();

        Domain::create([
            'tenant_id' => $tenantB->id,
            'domain' => self::HOST_B,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenantB = $tenantB;
    }

    /** @return mixed */
    private function runInSecondTenant(\Closure $callback)
    {
        return $this->tenantB->run($callback);
    }
}
