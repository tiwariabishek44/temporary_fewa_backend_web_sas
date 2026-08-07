<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PasswordResetApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('otp:send:forgot_password:user@example.com');
        RateLimiter::clear('otp:verify:forgot_password:user@example.com');
    }

    public function test_can_reset_password_using_valid_otp(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
            'purpose' => 'forgot_password',
        ])->assertOk();

        $response = $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'code' => '123456',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.success', true);

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_reset_requires_valid_code(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
            'purpose' => 'forgot_password',
        ])->assertOk();

        $response = $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'code' => '654321',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error.code', 'OTP_INVALID');
    }

    public function test_inactive_user_reset_does_not_leak_account_state(): void
    {
        // Anti-enumeration (audit finding LOW): an inactive account — which can
        // never obtain an OTP — and a totally unknown email must return the
        // IDENTICAL generic OTP error, so the response can't confirm the account
        // exists (previously: a distinct 403 ACCOUNT_INACTIVE vs 404).
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => false,
        ]);

        $inactive = $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'code' => '123456',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $unknown = $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'nobody@example.com',
            'code' => '123456',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $inactive->assertStatus(410)->assertJsonPath('error.code', 'OTP_EXPIRED');
        $unknown->assertStatus(410)->assertJsonPath('error.code', 'OTP_EXPIRED');
        $this->assertSame($inactive->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($inactive->json('error.code'), $unknown->json('error.code'));

        // The inactive account's password must be untouched.
        $this->assertFalse(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_password_reset_revokes_all_existing_tokens(): void
    {
        // Compromise-recovery (audit finding HIGH): a reset must kill every
        // pre-existing Sanctum token so a token stolen with the old password
        // does not survive the reset.
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'is_active' => true,
        ]);

        $user->createToken('old-device');
        $user->createToken('another-device');
        $this->assertSame(2, $user->tokens()->count());

        $this->postJson('/api/v1/auth/otp/send', [
            'email' => $user->email,
            'purpose' => 'forgot_password',
        ])->assertOk();

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'code' => '123456',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->assertSame(0, $user->fresh()->tokens()->count());
    }
}
