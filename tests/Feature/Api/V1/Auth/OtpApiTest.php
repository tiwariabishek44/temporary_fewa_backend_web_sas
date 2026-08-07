<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AppSetting;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class OtpApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        RateLimiter::clear('otp:send:login:user@example.com');
        RateLimiter::clear('otp:verify:login:user@example.com');
        RateLimiter::clear('otp:send:forgot_password:user@example.com');
        RateLimiter::clear('otp:verify:forgot_password:user@example.com');

        $this->configureOtpChannel('email');
        $this->setSmsFeature(false);
    }

    public function test_can_request_otp_code(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.dev_bypass', true);
        $response->assertJsonPath('data.dev_code', '123456');
        $response->assertJsonPath('data.channel', 'email');
    }

    public function test_can_request_forgot_password_otp_code(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
            'purpose' => 'forgot_password',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.channel', 'email');
    }

    public function test_forgot_password_send_response_is_non_enumerable(): void
    {
        // Anti-enumeration (audit finding MEDIUM): forgot-password send must
        // return the SAME production-observable response for a known active
        // account, an unknown email, and an inactive account — no distinct
        // 404 INVALID_CREDENTIALS / 403 ACCOUNT_INACTIVE that would confirm the
        // account. dev_code differs only in local/testing (dev_bypass) and is
        // null in production, so it is intentionally excluded from the parity
        // assertions.
        User::factory()->create(['email' => 'known@example.com', 'is_active' => true]);
        User::factory()->create(['email' => 'inactive@example.com', 'is_active' => false]);

        $known = $this->postJson('/api/v1/auth/otp/send', ['email' => 'known@example.com', 'purpose' => 'forgot_password']);
        $unknown = $this->postJson('/api/v1/auth/otp/send', ['email' => 'ghost@example.com', 'purpose' => 'forgot_password']);
        $inactive = $this->postJson('/api/v1/auth/otp/send', ['email' => 'inactive@example.com', 'purpose' => 'forgot_password']);

        foreach ([$known, $unknown, $inactive] as $response) {
            $response->assertOk();
            $response->assertJsonPath('error', null);
            $response->assertJsonPath('data.channel', 'email');
        }

        // Status + the tenant-wide fields (channel, expires_in) must match across
        // all three so the response cannot reveal which email exists.
        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->getStatusCode(), $inactive->getStatusCode());
        $this->assertSame($known->json('data.expires_in'), $unknown->json('data.expires_in'));
        $this->assertSame($known->json('data.channel'), $inactive->json('data.channel'));
    }

    public function test_can_verify_otp_code_and_receive_token(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ])->assertOk();

        $response = $this->postJson('/api/v1/auth/otp/verify', [
            'email' => $user->email,
            'code' => '123456',
            'device_name' => 'mobile',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'name', 'email', 'is_member'],
            ],
            'meta',
            'error',
        ]);
    }

    public function test_invalid_otp_returns_error(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ])->assertOk();

        $response = $this->postJson('/api/v1/auth/otp/verify', [
            'email' => $user->email,
            'code' => '654321',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'OTP_INVALID');
    }

    public function test_can_request_otp_code_via_sms(): void
    {
        $this->setSmsFeature(true);
        $this->configureOtpChannel('sms');

        config([
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.base_url' => 'https://fewatech.com.np/teams/api/sms',
            'sms.fewatech.retry_sleep' => 0,
        ]);

        Http::fake([
            'https://fewatech.com.np/teams/api/sms/send' => Http::response(['data' => ['message_id' => 1, 'status' => 'sent', 'points_charged' => 1]], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'user@example.com',
            'phone' => '9800000000',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.channel', 'sms');
        $response->assertJsonPath('data.dev_code', '123456');

        Http::assertSent(function ($request) use ($user) {
            return $request->url() === 'https://fewatech.com.np/teams/api/sms/send'
                && $request['to'] === [$user->phone];
        });
    }

    public function test_sms_channel_requires_phone_number(): void
    {
        $this->setSmsFeature(true);
        $this->configureOtpChannel('sms');

        config(['sms.fewatech.token' => 'tsk_live_test']);

        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
            'phone' => null,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'OTP_PHONE_REQUIRED');
    }

    public function test_sms_channel_allows_missing_token_in_local_env(): void
    {
        $this->setSmsFeature(true);
        $this->configureOtpChannel('sms');

        config(['sms.fewatech.token' => null]);

        Http::fake();

        $user = User::factory()->create([
            'email' => 'user@example.com',
            'phone' => '9800000000',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.channel', 'sms');
        $response->assertJsonPath('data.dev_code', '123456');

        Http::assertNothingSent();
    }

    public function test_can_request_and_verify_otp_by_phone(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'phone' => '9800000123',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'phone' => $user->phone,
        ])->assertOk()->assertJsonPath('data.dev_code', '123456');

        $response = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $user->phone,
            'code' => '123456',
            'device_name' => 'mobile',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'name', 'email', 'is_member'],
            ],
        ]);
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.user.phone', $user->phone);
    }

    public function test_otp_send_unknown_phone_returns_not_found(): void
    {
        $response = $this->postJson('/api/v1/auth/otp/send', [
            'phone' => '9809999999',
        ]);

        $response->assertStatus(404);
        $response->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_otp_send_requires_phone_or_email(): void
    {
        $response = $this->postJson('/api/v1/auth/otp/send', []);

        $response->assertStatus(422);
    }

    public function test_invalid_purpose_returns_validation_error(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
            'purpose' => 'registration',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $response->assertJsonStructure(['error' => ['details' => ['purpose']]]);
    }

    private function configureOtpChannel(string $channel): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'auth.otp_channel'],
            ['value_string' => $channel]
        );

        Settings::flushCache();
    }

    private function setSmsFeature(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'features.enable_sms'],
            ['value_bool' => $enabled]
        );

        Settings::flushCache();
    }
}
