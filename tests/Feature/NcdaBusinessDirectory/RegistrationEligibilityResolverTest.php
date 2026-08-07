<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Models\User;
use App\Support\NcdaBusinessDirectory\RegistrationEligibilityResolver;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fork of Tests\Feature\BusinessDirectory\RegistrationEligibilityResolverTest.
 * Exercises App\Support\NcdaBusinessDirectory\RegistrationEligibilityResolver
 * (forked in Task 7), used by the NCDA user Form Livewire component to gate
 * new-listing registration.
 */
class RegistrationEligibilityResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_defaults_to_both_when_no_setting_row_exists(): void
    {
        $this->assertSame('both', RegistrationEligibilityResolver::policy());
    }

    public function test_policy_falls_back_to_both_for_an_unknown_stored_value(): void
    {
        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => ['registration_eligibility' => 'garbage'],
        ]);

        $this->assertSame('both', RegistrationEligibilityResolver::policy());
    }

    public function test_members_only_policy_allows_members_and_blocks_non_members(): void
    {
        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);
        $nonMember = User::factory()->create(['is_member' => false]);

        $this->assertTrue(RegistrationEligibilityResolver::membersOnly());
        $this->assertTrue(RegistrationEligibilityResolver::userCanRegister($member));
        $this->assertFalse(RegistrationEligibilityResolver::userCanRegister($nonMember));
        $this->assertSame('members_only', RegistrationEligibilityResolver::reasonCode($nonMember));
        $this->assertNull(RegistrationEligibilityResolver::reasonCode($member));
    }

    public function test_registered_and_both_policies_allow_any_authenticated_user(): void
    {
        $nonMember = User::factory()->create(['is_member' => false]);

        foreach (['registered', 'both'] as $policy) {
            AppSetting::query()->updateOrCreate(
                ['key' => 'ncda_business_directory'],
                ['value_json' => ['registration_eligibility' => $policy]],
            );

            $this->assertFalse(RegistrationEligibilityResolver::membersOnly());
            $this->assertTrue(RegistrationEligibilityResolver::userCanRegister($nonMember));
        }
    }

    public function test_guest_can_never_register(): void
    {
        $this->assertFalse(RegistrationEligibilityResolver::userCanRegister(null));
    }

    public function test_reason_code_is_null_for_guest(): void
    {
        $this->assertNull(RegistrationEligibilityResolver::reasonCode(null));
    }
}
