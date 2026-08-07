<?php

namespace Tests\Unit\Auth;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Auth\LoginIdentifierResolver;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoginIdentifierResolverTest extends TestCase
{
    use RefreshDatabase;

    private LoginIdentifierResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(LoginIdentifierResolver::class);
    }

    public function test_resolves_user_by_email(): void
    {
        $user = User::factory()->create([
            'email' => 'resolve@example.com',
            'phone' => '9800000001',
        ]);

        $this->assertSame($user->id, $this->resolver->resolve('resolve@example.com')?->id);
    }

    public function test_email_lookup_is_case_insensitive(): void
    {
        $user = User::factory()->create(['email' => 'mixed@example.com']);

        $this->assertSame($user->id, $this->resolver->resolve('MiXeD@Example.COM')?->id);
    }

    public function test_resolves_user_by_phone_in_various_formats(): void
    {
        $user = User::factory()->create([
            'email' => 'phone@example.com',
            'phone' => '9843223774',
        ]);

        // Any formatting that normalises (via PhoneNumber::digits) to the stored
        // 10-digit value resolves — spaces, dashes, and grouping punctuation.
        foreach (['9843223774', '98-4322-3774', '98 4322 3774', '(984) 322-3774'] as $input) {
            $this->assertSame(
                $user->id,
                $this->resolver->resolve($input)?->id,
                "Failed resolving phone input: {$input}"
            );
        }
    }

    public function test_country_code_prefixed_number_does_not_resolve(): void
    {
        // PhoneNumber::digits() does NOT strip a country code, so a +977-prefixed
        // number is 13 digits and fails the 10-digit gate — identical to how
        // OtpService (assertTenDigits) treats phones. Phones are stored as bare
        // 10-digit values, so this must NOT match (returns null → generic fail).
        User::factory()->create(['phone' => '9843223774']);

        $this->assertNull($this->resolver->resolve('+977-9843223774'));
    }

    public function test_returns_null_when_phone_login_disabled(): void
    {
        $user = User::factory()->create([
            'email' => 'gated@example.com',
            'phone' => '9811111111',
        ]);

        AppSetting::updateValue('auth.allow_phone_login', ['value_bool' => false]);
        Settings::flushCache();

        $this->assertNull($this->resolver->resolve('9811111111'));
        // Email must keep working regardless of the phone toggle.
        $this->assertSame($user->id, $this->resolver->resolve('gated@example.com')?->id);
    }

    public function test_returns_null_for_unknown_identifier(): void
    {
        $this->assertNull($this->resolver->resolve('nobody@example.com'));
        $this->assertNull($this->resolver->resolve('9999999999'));
    }

    public function test_returns_null_for_non_phone_numeric_junk(): void
    {
        User::factory()->create(['phone' => '9843223774']);

        // Wrong length → not a valid 10-digit phone → null (generic failure).
        $this->assertNull($this->resolver->resolve('12345'));
        $this->assertNull($this->resolver->resolve(''));
        $this->assertNull($this->resolver->resolve('   '));
    }
}
