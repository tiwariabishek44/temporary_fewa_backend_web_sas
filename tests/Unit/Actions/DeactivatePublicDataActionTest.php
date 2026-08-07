<?php

namespace Tests\Unit\Actions;

use App\Actions\Account\DeactivatePublicDataAction;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DeactivatePublicDataActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Minimal location fixtures required by the BusinessListing factory FKs.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_unlists_active_business_listing_but_keeps_account_active(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $listing = BusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => BusinessListing::STATUS_ACTIVE,
        ]);

        (new DeactivatePublicDataAction)($user);

        $this->assertSame(BusinessListing::STATUS_UNLISTED, $listing->refresh()->status);
        $this->assertTrue((bool) $user->refresh()->is_active);
        $this->assertFalse($user->trashed());
    }

    public function test_unlists_pending_listing_too(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $listing = BusinessListing::factory()->pending()->create(['user_id' => $user->id]);

        (new DeactivatePublicDataAction)($user);

        $this->assertSame(BusinessListing::STATUS_UNLISTED, $listing->refresh()->status);
    }

    public function test_records_unlisted_audit_columns(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $listing = BusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => BusinessListing::STATUS_ACTIVE,
        ]);

        (new DeactivatePublicDataAction)($user);

        $listing->refresh();
        $this->assertNotNull($listing->unlisted_at);
    }

    public function test_leaves_rejected_listing_untouched(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $listing = BusinessListing::factory()->rejected()->create(['user_id' => $user->id]);

        (new DeactivatePublicDataAction)($user);

        $this->assertSame(BusinessListing::STATUS_REJECTED, $listing->refresh()->status);
    }

    public function test_delists_member_from_public_directory_but_keeps_membership_active(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '15']);
        $user = User::factory()->create(['is_active' => true, 'is_member' => true]);
        $member = Member::factory()
            ->for($type, 'membershipType')
            ->for($user, 'user')
            ->create(['is_active' => true, 'is_public' => true]);

        // Sanity: the member is publicly listed before the action runs.
        $this->assertTrue(
            Member::publiclyListed()->whereKey($member->id)->exists(),
            'Member should be publicly listed before data removal.'
        );

        (new DeactivatePublicDataAction)($user);

        $member->refresh();
        $user->refresh();

        // Directory visibility removed...
        $this->assertFalse((bool) $member->is_public);
        $this->assertFalse(
            Member::publiclyListed()->whereKey($member->id)->exists(),
            'Member must no longer appear in publiclyListed() after data removal.'
        );

        // ...but membership + account stay fully intact and usable.
        $this->assertTrue((bool) $member->is_active);
        $this->assertTrue((bool) $user->is_active);
        $this->assertFalse($user->trashed());
    }
}
