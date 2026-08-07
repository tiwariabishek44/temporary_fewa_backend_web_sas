<?php

namespace Tests\Unit\Support\Visibility;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\User;
use App\Support\Settings\Settings;
use App\Support\Visibility\AudienceScope;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AudienceScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Settings::flushCache();
        parent::tearDown();
    }

    public function test_get_returns_default_registered_when_unset(): void
    {
        $this->assertSame('registered', AudienceScope::get('recall'));
    }

    public function test_get_returns_stored_value(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'members_only', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();

        $this->assertSame('members_only', AudienceScope::get('recall'));
    }

    public function test_user_can_see_when_scope_registered_and_authed(): void
    {
        $user = User::factory()->create();
        $this->assertTrue(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_anonymous_cannot_see_even_registered_scope(): void
    {
        $this->assertFalse(AudienceScope::userCanSee(null, 'recall'));
    }

    public function test_user_without_active_member_cannot_see_members_only(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'members_only', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => false]);
        $this->assertFalse(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_user_with_active_member_can_see_members_only(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'members_only', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->for($user)->create(['is_active' => true, 'suspended_at' => null]);
        $this->assertTrue(AudienceScope::userCanSee($user, 'recall'));
    }

    public function test_suspended_member_cannot_see_members_only(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'members_only', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();

        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->for($user)->create(['is_active' => true, 'suspended_at' => now()]);
        $this->assertFalse(AudienceScope::userCanSee($user, 'recall'));
    }
}
