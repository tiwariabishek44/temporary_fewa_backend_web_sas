<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AppSetting;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Phone-OR-email login for the mobile/user API. Self-contained: it seeds a
 * real tenant + host-matching Domain row so the tenant-API routes resolve via
 * the actual middleware pipeline (mirrors tests/Feature/SubOrgs/NestedHost
 * RoutingTest's host-based HTTP pattern).
 */
class LoginByIdentifierApiTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'loginapi.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('loginapi');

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

    private function setPhoneLogin(bool $enabled): void
    {
        $this->tenant->run(function () use ($enabled) {
            AppSetting::updateValue('auth.allow_phone_login', ['value_bool' => $enabled]);
            Settings::flushCache();
        });
    }

    public function test_login_by_email_still_works(): void
    {
        $user = User::factory()->create([
            'email' => 'email@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'email' => 'email@example.com',
            'password' => 'secret',
            'device_name' => 'postman',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_by_phone_works_when_enabled(): void
    {
        $user = User::factory()->create([
            'phone' => '9843223774',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'identifier' => '9843223774',
            'password' => 'secret',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
    }

    public function test_login_by_phone_rejected_when_disabled(): void
    {
        $this->setPhoneLogin(false);

        User::factory()->create([
            'phone' => '9843223775',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'identifier' => '9843223775',
            'password' => 'secret',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_unknown_identifier_returns_401(): void
    {
        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'identifier' => 'nobody@example.com',
            'password' => 'secret',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_inactive_user_returns_403(): void
    {
        User::factory()->create([
            'phone' => '9843223776',
            'password' => Hash::make('secret'),
            'is_active' => false,
        ]);

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'identifier' => '9843223776',
            'password' => 'secret',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    public function test_legacy_client_sending_phone_in_email_field_works(): void
    {
        $user = User::factory()->create([
            'phone' => '9843223777',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'email' => '9843223777',
            'password' => 'secret',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
    }

    public function test_missing_identifier_returns_validation_error(): void
    {
        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'password' => 'secret',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['identifier']);
    }
}
