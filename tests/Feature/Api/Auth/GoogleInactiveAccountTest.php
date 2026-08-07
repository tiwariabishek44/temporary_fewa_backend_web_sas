<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Auth;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Google sign-in with a DEACTIVATED account must return 403 ACCOUNT_INACTIVE.
 *
 * Both controllers called:
 *     ApiResponse::error('ACCOUNT_INACTIVE', __('auth.account_inactive'), 403)
 *
 * but the signature is
 *     error(string $code, string $message, array $details = [], int $status = 400, ...)
 *
 * so the `403` bound to `array $details` — a TypeError. The endpoint answered
 * 500 and could never produce the 403 it was written to return. The v1
 * occurrence is PRE-EXISTING (it predates this branch); fixing it turns a broken
 * 500 into the intended 403, so it is a bug fix rather than a v1 contract
 * change — nothing could have depended on the TypeError.
 *
 * This test spans both versions on purpose: the bug was copied from v1 into v2,
 * and a single regression test keeps them honest together.
 */
class GoogleInactiveAccountTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'googleinactive.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('ginactive');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * Stub the Google round-trip: a verified id_token that resolves to the
     * given (inactive) account. Only the ACCOUNT-STATE branch is under test.
     */
    private function stubGoogleFor(string $email): void
    {
        $this->mock(GoogleAuthService::class, function ($mock) use ($email): void {
            $mock->shouldReceive('verifyIdToken')->andReturn([
                'google_id' => 'google-oauth2|inactive',
                'name' => 'Inactive Person',
                'email' => $email,
                'avatar_url' => null,
            ]);

            $mock->shouldReceive('findOrCreateUser')->andReturnUsing(
                fn (): ?User => User::query()->where('email', $email)->first()
            );
        });
    }

    private function makeInactiveUser(string $email): void
    {
        $this->tenant->run(function () use ($email): void {
            User::factory()->create(['email' => $email])
                ->forceFill(['is_active' => false])
                ->save();
        });
    }

    public function test_v1_google_login_returns_403_for_inactive_account(): void
    {
        $this->makeInactiveUser('ginactive-v1@example.com');
        $this->stubGoogleFor('ginactive-v1@example.com');

        $this->postJson('http://'.self::HOST.'/api/v1/auth/google', ['id_token' => 'stub'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    public function test_v2_google_login_returns_403_for_inactive_account(): void
    {
        $this->makeInactiveUser('ginactive-v2@example.com');
        $this->stubGoogleFor('ginactive-v2@example.com');

        $this->postJson('http://'.self::HOST.'/api/v2/auth/google', ['id_token' => 'stub'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }
}
