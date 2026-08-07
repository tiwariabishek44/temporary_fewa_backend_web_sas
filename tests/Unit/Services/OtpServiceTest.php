<?php

namespace Tests\Unit\Services;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Auth\Exceptions\OtpException;
use App\Services\Auth\OtpService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear('otp:send:login:test@example.com');
        RateLimiter::clear('otp:verify:login:test@example.com');
        RateLimiter::clear('otp:send:forgot_password:test@example.com');
        RateLimiter::clear('otp:verify:forgot_password:test@example.com');
        Mail::fake();
    }

    public function test_send_returns_ttl_and_dev_code_in_testing(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $service = new OtpService;

        $result = $service->send($user);

        $this->assertSame(300, $result['expires_in']);
        $this->assertSame('123456', $result['dev_code']);
    }

    public function test_verify_accepts_valid_code(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $service = new OtpService;

        $service->send($user);

        $service->verify($user, '123456');

        $this->assertTrue(true); // No exception thrown.
    }

    public function test_verify_rejects_invalid_code(): void
    {
        $this->expectException(OtpException::class);
        $this->expectExceptionMessage('The OTP code is invalid.');

        $user = User::factory()->create(['email' => 'test@example.com']);
        $service = new OtpService;

        $service->send($user);

        $service->verify($user, '000000');
    }

    public function test_otp_cache_key_is_tenant_namespaced(): void
    {
        // Tenant-isolation (audit finding MEDIUM): OTP codes live on the SHARED
        // cache backend, so the key MUST carry the TenantCache prefix
        // ("central:…" here, since no tenant is initialized in this unit test;
        // "tenant:{id}:…" under a tenant) — never the bare key that would let a
        // same-email user in another tenant clobber this code.
        $user = User::factory()->create(['email' => 'test@example.com']);
        $service = new OtpService;

        $service->send($user);

        $this->assertTrue(Cache::has('central:otp:code:login:test@example.com'));
        $this->assertFalse(Cache::has('otp:code:login:test@example.com'));
    }

    public function test_send_sms_throws_when_phone_not_ten_digits(): void
    {
        AppSetting::updateValue('auth.otp_channel', ['value_string' => 'sms']);
        AppSetting::updateValue('features.enable_sms', ['value_bool' => true]);
        Settings::flushCache();

        $user = User::factory()->create([
            'email' => 'test@example.com',
            'phone' => '98123',
        ]);

        $service = new OtpService;

        $this->expectException(OtpException::class);
        $this->expectExceptionMessage('Phone number must be exactly 10 digits.');

        $service->send($user);
    }
}
