<?php

namespace Tests\Unit\Actions;

use App\Actions\Account\AnonymizeUserAction;
use App\Models\DeviceToken;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AnonymizeUserActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymizes_user_frees_phone_soft_deletes_and_stops_notifications(): void
    {
        $user = User::factory()->create([
            'name' => 'Sita',
            'phone' => '9811111111',
            'email' => 's@x.com',
            'is_active' => true,
            'is_member' => true,
            'avatar_url' => 'https://x/y.jpg',
            'pan_number_en' => '123',
            'google_id' => 'g-123',
        ]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        (new AnonymizeUserAction)($user->fresh(), 'left the org');

        $user->refresh();

        $this->assertSame('Account User', $user->name);
        $this->assertNull($user->phone);
        // users.email is NOT NULL + UNIQUE → tombstoned, not nulled.
        $this->assertSame("deleted+{$user->id}@removed.local", $user->email);
        $this->assertNull($user->avatar_url);
        $this->assertNull($user->pan_number_en);
        $this->assertNull($user->google_id);
        $this->assertFalse((bool) $user->is_active);
        $this->assertFalse((bool) $user->is_member);
        $this->assertNotNull($user->deletion_requested_at);
        $this->assertSame('left the org', $user->deletion_reason);
        $this->assertTrue($user->trashed());
        $this->assertFalse($user->canBeNotified());

        $this->assertSame(
            0,
            DeviceToken::where('user_id', $user->id)->where('is_active', true)->count()
        );
    }

    public function test_delists_member_and_nulls_member_pii_but_keeps_member_row(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '17']);
        $user = User::factory()->create(['is_active' => true, 'is_member' => true, 'email' => 'm@x.com']);
        $member = Member::factory()
            ->for($type, 'membershipType')
            ->for($user, 'user')
            ->create([
                'is_active' => true,
                'is_public' => true,
                'profile_photo_path' => 'custom/profile.jpg',
            ]);

        // Sanity: listed before anonymize.
        $this->assertTrue(Member::publiclyListed()->whereKey($member->id)->exists());

        (new AnonymizeUserAction)($user->fresh(), 'left the org');

        $member->refresh();

        // De-listed from every public surface (publiclyListed scope filters is_public).
        $this->assertFalse((bool) $member->is_public);
        $this->assertFalse(Member::publiclyListed()->whereKey($member->id)->exists());

        // Member-level public PII nulled (profile photo; banner now lives on users).
        $this->assertNull($member->profile_photo_path);
        $this->assertNull($member->profile_photo_file_id);

        // Membership row preserved (not deleted, is_active untouched) for
        // term/payment-history integrity.
        $this->assertTrue((bool) $member->is_active);
        $this->assertNotNull(Member::find($member->id));
    }

    public function test_frees_phone_number_so_same_number_can_register_again(): void
    {
        $user = User::factory()->create(['phone' => '9822222222', 'email' => 'a@b.com']);

        (new AnonymizeUserAction)($user, null);

        // The unique index must no longer hold the freed number, so the same
        // phone registers a brand new user row.
        $fresh = User::factory()->create(['phone' => '9822222222', 'email' => 'new@b.com']);

        $this->assertNotSame($user->id, $fresh->id);
        // Only the new (non-trashed) row holds the freed number.
        $this->assertSame(1, User::where('phone', '9822222222')->count());
    }
}
