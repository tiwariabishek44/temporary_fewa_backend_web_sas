<?php

namespace Tests\Unit\Support\Settings;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SettingsMembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    private function setKey(string $key, array $columns): void
    {
        AppSetting::query()->where('key', $key)->delete();
        AppSetting::create(array_merge(['key' => $key], $columns));
        Settings::flushCache();
    }

    private function unsetKey(string $key): void
    {
        AppSetting::query()->where('key', $key)->delete();
        Settings::flushCache();
    }

    public function test_membership_has_types_returns_seeded_value(): void
    {
        $this->setKey('membership.has_types', ['value_bool' => false]);

        $this->assertFalse(Settings::membershipHasTypes());
    }

    public function test_membership_has_types_defaults_true_when_unset(): void
    {
        $this->unsetKey('membership.has_types');

        $this->assertTrue(Settings::membershipHasTypes());
    }

    public function test_membership_requires_payment_returns_seeded_value(): void
    {
        $this->setKey('membership.requires_payment', ['value_bool' => false]);

        $this->assertFalse(Settings::membershipRequiresPayment());
    }

    public function test_membership_requires_payment_defaults_true_when_unset(): void
    {
        $this->unsetKey('membership.requires_payment');

        $this->assertTrue(Settings::membershipRequiresPayment());
    }

    public function test_membership_requires_approval_returns_seeded_value(): void
    {
        $this->setKey('membership.requires_approval', ['value_bool' => false]);

        $this->assertFalse(Settings::membershipRequiresApproval());
    }

    public function test_membership_requires_approval_defaults_true_when_unset(): void
    {
        $this->unsetKey('membership.requires_approval');

        $this->assertTrue(Settings::membershipRequiresApproval());
    }

    public function test_membership_grace_period_days_returns_seeded_value(): void
    {
        $this->setKey('membership.grace_period_days', ['value_int' => 21]);

        $this->assertSame(21, Settings::membershipGracePeriodDays());
    }

    public function test_membership_grace_period_days_defaults_to_seven_when_unset(): void
    {
        $this->unsetKey('membership.grace_period_days');

        $this->assertSame(7, Settings::membershipGracePeriodDays());
    }

    public function test_membership_payment_methods_returns_seeded_value(): void
    {
        $this->setKey('membership.payment_methods', ['value_json' => ['esewa', 'khalti']]);

        $this->assertSame(['esewa', 'khalti'], Settings::membershipPaymentMethods());
    }

    public function test_membership_payment_methods_defaults_to_manual_slip_when_unset(): void
    {
        $this->unsetKey('membership.payment_methods');

        $this->assertSame(['manual_slip'], Settings::membershipPaymentMethods());
    }

    public function test_default_membership_type_id_returns_seeded_int(): void
    {
        $this->setKey('membership.default_type_id', ['value_int' => 42]);

        $this->assertSame(42, Settings::defaultMembershipTypeId());
    }

    public function test_default_membership_type_id_returns_null_when_unset(): void
    {
        $this->unsetKey('membership.default_type_id');

        $this->assertNull(Settings::defaultMembershipTypeId());
    }
}
