<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Auth;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Server-side phone normalization at the API register write path (task-217).
 *
 * Proves the outage-class bug is closed server-side: whatever formatting a
 * client sends — "+977 98…", "98-…", or bare "98…" — the stored users.phone
 * lands on the SAME bare 10-digit value the login resolver matches on, so the
 * `unique:users,phone` rule catches duplicates-in-disguise and the owner can
 * log in afterwards. A legit 10-digit number that merely starts with "977" is
 * NOT truncated.
 *
 * Mirrors LoginByIdentifierApiTest: a real tenant + host-matching Domain so the
 * tenant-API register route resolves through the actual middleware pipeline.
 */
class RegisterPhoneNormalizationApiTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'registerapi.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('registerapi');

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

    public function test_register_stores_bare_ten_digit_phone_for_a_plus_977_input(): void
    {
        $response = $this->postJson($this->url('/api/v1/auth/register'), [
            'name' => 'Country Prefix User',
            'email' => 'prefix@example.com',
            'phone' => '+977 9843223774',
            'password' => 'password123',
        ]);

        $response->assertCreated();
        // The API echoes the CANONICAL stored value, not the raw "+977 …" input.
        $response->assertJsonPath('data.user.phone', '9843223774');

        $this->assertSame(
            '9843223774',
            User::query()->where('email', 'prefix@example.com')->value('phone'),
            'The +977-prefixed phone must be stored as the bare 10-digit login form.'
        );
    }

    public function test_a_legit_ten_digit_number_starting_977_is_not_truncated_on_register(): void
    {
        $response = $this->postJson($this->url('/api/v1/auth/register'), [
            'name' => 'Local 977 User',
            'email' => 'local977@example.com',
            'phone' => '9771234567',
            'password' => 'password123',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.user.phone', '9771234567');

        $this->assertSame(
            '9771234567',
            User::query()->where('email', 'local977@example.com')->value('phone'),
            'A bare 10-digit number starting 977 must NOT be treated as country-prefixed.'
        );
    }

    public function test_plus_977_and_dashed_forms_collide_with_a_stored_bare_number_on_unique(): void
    {
        // Seed the incumbent account THROUGH THE API rather than with a factory.
        // The test body writes on the `mysql` connection inside RefreshDatabase's
        // uncommitted transaction, whereas the HTTP request runs on a separate
        // `tenant` PDO session — so a factory-made row is invisible to the
        // request, `unique` would wrongly pass, and the INSERT would then block
        // on the unique index until a lock-wait timeout. Registering via the API
        // puts the row on the same session the later requests use.
        $seed = $this->postJson($this->url('/api/v1/auth/register'), [
            'name' => 'Existing User',
            'email' => 'existing@example.com',
            'phone' => '9843223774',
            'password' => 'password123',
        ]);

        $seed->assertCreated();
        $seed->assertJsonPath('data.user.phone', '9843223774');

        // A +977-prefixed re-registration of the SAME number must be rejected as
        // a duplicate (normalized to the identical stored value before `unique`).
        $plus977 = $this->postJson($this->url('/api/v1/auth/register'), [
            'name' => 'Duplicate Prefix',
            'email' => 'dup-prefix@example.com',
            'phone' => '+977 9843223774',
            'password' => 'password123',
        ]);

        // This app renders validation failures through its own envelope
        // (bootstrap/app.php → ApiResponse::error), so the per-field errors live
        // at error.details.<field>, not Laravel's default top-level `errors`.
        $plus977->assertStatus(422);
        $plus977->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('phone', $plus977->json('error.details'));

        // Same for a dash/space-formatted form of the same number.
        $dashed = $this->postJson($this->url('/api/v1/auth/register'), [
            'name' => 'Duplicate Dashed',
            'email' => 'dup-dashed@example.com',
            'phone' => '98-4322-3774',
            'password' => 'password123',
        ]);

        $dashed->assertStatus(422);
        $dashed->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('phone', $dashed->json('error.details'));

        // And no duplicate-in-disguise row was created for either attempt.
        $this->assertSame(1, User::query()->where('phone', '9843223774')->count());
        $this->assertSame(0, User::query()->whereIn('email', ['dup-prefix@example.com', 'dup-dashed@example.com'])->count());
    }
}
