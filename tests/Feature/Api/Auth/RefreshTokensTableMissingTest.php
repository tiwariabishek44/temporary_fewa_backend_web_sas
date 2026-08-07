<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Auth;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * DEPLOY-WINDOW SAFETY.
 *
 * Shipping code and running `tenants:migrate` are NOT atomic, so for a period
 * after deploy a tenant runs the new code against a database with no
 * `refresh_tokens` table. Four v1 paths now call into RefreshTokenService:
 * logout, password reset, password change and account anonymization. If those
 * calls hit a missing table, v1 LOGOUT and v1 PASSWORD RESET go down for that
 * tenant — i.e. for its shipped mobile apps.
 *
 * The suite hides this by construction (tests always migrate), so this test
 * removes the table deliberately and asserts the v1 surface still works.
 *
 * Skipping revocation when the table is absent is semantically correct, not
 * failing open: with no table there are no refresh-token families, so there is
 * nothing that could be left un-revoked.
 */
class RefreshTokensTableMissingTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'nomigrate.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('nomigrate');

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
        // Restore the table so a shared tenant DB is left consistent for any
        // later process, then clear the service's memo again.
        $this->tenant->run(function (): void {
            if (! Schema::hasTable('refresh_tokens')) {
                (require base_path('database/migrations/tenant/2026_07_19_120000_create_refresh_tokens_table.php'))->up();
            }
        });

        $this->forgetTableExistsCache();

        parent::tearDown();
    }

    /**
     * RefreshTokenService memoises a POSITIVE table check for the process. An
     * earlier test in this process may already have cached "exists", so clear
     * it before simulating the un-migrated tenant.
     */
    private function forgetTableExistsCache(): void
    {
        $property = (new ReflectionClass(RefreshTokenService::class))->getProperty('tableExistsCache');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }

    private function dropRefreshTokensTable(): void
    {
        $this->forgetTableExistsCache();

        $this->tenant->run(function (): void {
            Schema::dropIfExists('refresh_tokens');
        });
    }

    public function test_v1_logout_and_password_change_survive_an_unmigrated_tenant(): void
    {
        [$plainToken] = $this->tenant->run(function (): array {
            $user = User::factory()->create([
                'email' => 'nomigrate-logout@example.com',
                'password' => Hash::make('old-pass-1'),
            ]);

            return [$user->createToken('legacy-build')->plainTextToken];
        });

        $this->dropRefreshTokensTable();

        $this->tenant->run(function (): void {
            $this->assertFalse(Schema::hasTable('refresh_tokens'), 'precondition: table must be absent');
        });

        // v1 password change — must not 500 on the missing table.
        $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->patchJson('http://'.self::HOST.'/api/v1/me/password', [
                'current_password' => 'old-pass-1',
                'new_password' => 'brand-new-pass-9',
                'new_password_confirmation' => 'brand-new-pass-9',
            ])
            ->assertOk()
            ->assertJsonPath('data.updated', true);
    }

    public function test_v1_logout_survives_an_unmigrated_tenant(): void
    {
        [$plainToken] = $this->tenant->run(function (): array {
            $user = User::factory()->create(['email' => 'nomigrate-logout2@example.com']);

            return [$user->createToken('legacy-build')->plainTextToken];
        });

        $this->dropRefreshTokensTable();

        $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->postJson('http://'.self::HOST.'/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.revoked', true);
    }
}
