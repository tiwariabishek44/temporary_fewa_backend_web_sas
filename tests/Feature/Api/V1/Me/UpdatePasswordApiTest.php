<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Me;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Compromise-recovery for the authenticated (mobile) change-password path.
 *
 * PATCH /api/v1/me/password must revoke every OTHER Sanctum token while keeping
 * the caller's current token alive, so a token stolen with the old password
 * dies the moment the user changes it. A REAL bearer token is used (not
 * Sanctum::actingAs, whose TransientToken has a null id) so currentAccessToken()
 * resolves to a persisted row and the "keep the current token" branch is
 * genuinely exercised.
 *
 * TENANCY: /api/v1/me/password lives in routes/tenant-api.php, so it only
 * resolves on a request carrying a TENANT HOST — a bare-path request 404s before
 * reaching the controller. Mirrors RegisterPhoneNormalizationApiTest: a real
 * tenant + host-matching Domain, and every request built through url().
 *
 * Fixtures are created inside $tenant->run() ON PURPOSE. Tenancy binds a
 * SEPARATE `tenant` PDO session for the request, whereas RefreshDatabase wraps
 * the test body's `mysql` session in an uncommitted transaction — so a
 * factory-made user would be INVISIBLE to the HTTP request (it would 401) and
 * the insert could block on a unique index until a lock-wait timeout. Running
 * fixture + read-back inside $tenant->run() puts them on the same session the
 * request uses. (Those writes commit, so each test uses distinct emails.)
 */
class UpdatePasswordApiTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'mepassword.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('mepassword');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    private function url(string $path): string
    {
        return 'http://'.self::HOST.$path;
    }

    public function test_password_change_revokes_other_tokens_but_keeps_current(): void
    {
        [$userId, $otherId, $currentId, $plainToken] = $this->tenant->run(function () {
            $user = User::factory()->create([
                'email' => 'revoke-keep@example.com',
                'password' => Hash::make('current-pass-1'),
            ]);

            $other = $user->createToken('other-device');
            $current = $user->createToken('this-device');
            $this->assertSame(2, $user->tokens()->count());

            return [
                $user->id,
                $other->accessToken->getKey(),
                $current->accessToken->getKey(),
                $current->plainTextToken,
            ];
        });

        $response = $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->patchJson($this->url('/api/v1/me/password'), [
                'current_password' => 'current-pass-1',
                'new_password' => 'new-pass-9999',
                'new_password_confirmation' => 'new-pass-9999',
            ]);

        $response->assertOk()->assertJsonPath('data.updated', true);

        $this->tenant->run(function () use ($userId, $otherId, $currentId) {
            $user = User::query()->findOrFail($userId);
            $survivingIds = $user->tokens()->pluck('id')->all();

            $this->assertCount(1, $survivingIds, 'only the caller\'s current token should survive');
            $this->assertContains($currentId, $survivingIds);
            $this->assertNotContains($otherId, $survivingIds);
            $this->assertTrue(Hash::check('new-pass-9999', $user->password));
        });
    }

    public function test_wrong_current_password_is_rejected_and_revokes_nothing(): void
    {
        [$userId, $plainToken] = $this->tenant->run(function () {
            $user = User::factory()->create([
                'email' => 'wrong-current@example.com',
                'password' => Hash::make('current-pass-1'),
            ]);

            $current = $user->createToken('this-device');
            $user->createToken('other-device');

            return [$user->id, $current->plainTextToken];
        });

        $response = $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->patchJson($this->url('/api/v1/me/password'), [
                'current_password' => 'wrong-password',
                'new_password' => 'new-pass-9999',
                'new_password_confirmation' => 'new-pass-9999',
            ]);

        $response->assertStatus(422);

        $this->tenant->run(function () use ($userId) {
            $user = User::query()->findOrFail($userId);

            $this->assertSame(2, $user->tokens()->count());
            $this->assertTrue(Hash::check('current-pass-1', $user->password));
        });
    }
}
