<?php

namespace Tests\Unit\Members;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Members\MemberIdCardAccess;
use App\Support\Members\MemberShortcuts;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MemberShortcutsTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->tenant = $this->createTestTenant('youshort');
    }

    public function test_guest_gets_empty_list(): void
    {
        $this->assertSame([], MemberShortcuts::for(null));
    }

    public function test_unverified_user_with_no_card_gets_shortcuts_without_id_card(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => false]);

            $items = MemberShortcuts::for($user);
            $keys = array_column($items, 'key');

            // No membership verification AND no card → no ID Card shortcut.
            $this->assertNotContains('id-card', $keys);
            // Auth-only shortcuts (no module gate, route always registered) are present.
            $this->assertContains('profile', $keys);
            $this->assertContains('support', $keys);
            // Every returned shortcut points at a registered route.
            foreach ($items as $item) {
                $this->assertTrue(Route::has($item['route']), $item['route']);
                $this->assertArrayHasKey('params', $item);
                $this->assertArrayHasKey('icon', $item);
            }
        });
    }

    /**
     * ORDER. `id-card` was never mis-ordered — it has always been index 0 of the
     * candidate array, immediately before `notifications`. It was being FILTERED
     * OUT (verifiedOnly). This pins the adjacency so a future edit to the
     * candidate list cannot silently move it.
     */
    public function test_id_card_sits_immediately_before_notifications(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => true]);
            Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            $keys = array_column(MemberShortcuts::for($user->fresh()), 'key');

            $idCardIndex = array_search('id-card', $keys, true);
            $notificationsIndex = array_search('notifications', $keys, true);

            $this->assertNotFalse($idCardIndex, 'a verified member must get the ID Card shortcut');
            $this->assertNotFalse($notificationsIndex);
            $this->assertSame(0, $idCardIndex, 'ID Card must be the first shortcut');
            $this->assertSame($idCardIndex + 1, $notificationsIndex, 'ID Card must sit immediately before Notifications');
        });
    }

    /**
     * THE BUG. MembershipDeprovisioningService clears users.is_member AND
     * members.is_active when a term lapses. Under the old `verifiedOnly` filter
     * this member — holding a valid, un-revoked, member-visible card — lost the
     * shortcut to look at it. The gate is now "has a card OR is verified".
     */
    public function test_unverified_member_holding_a_card_still_gets_the_id_card_shortcut(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => false]);
            $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

            $this->issue($member);

            $keys = array_column(MemberShortcuts::for($user->fresh()), 'key');

            $this->assertContains('id-card', $keys);
            $this->assertSame(0, array_search('id-card', $keys, true));
        });
    }

    public function test_a_revoked_card_does_not_unlock_the_shortcut(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => false]);
            $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

            $this->issue($member, ['revoked_at' => now()]);

            $keys = array_column(MemberShortcuts::for($user->fresh()), 'key');

            $this->assertNotContains('id-card', $keys);
        });
    }

    public function test_a_superseded_card_does_not_unlock_the_shortcut(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => false]);
            $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

            $this->issue($member, ['superseded_at' => now()]);

            $keys = array_column(MemberShortcuts::for($user->fresh()), 'key');

            $this->assertNotContains('id-card', $keys);
        });
    }

    public function test_a_card_hidden_from_the_member_does_not_unlock_the_shortcut(): void
    {
        $this->tenant->run(function () {
            MemberIdCardAccess::flush();

            $user = User::factory()->create(['is_member' => false]);
            $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => false]);

            $this->issue($member, ['visible_to_member' => false]);

            $keys = array_column(MemberShortcuts::for($user->fresh()), 'key');

            $this->assertNotContains('id-card', $keys);
        });
    }

    /** A generated, member-visible, current card for $member. */
    private function issue(Member $member, array $attrs = []): IdCardIssue
    {
        $template = IdCardTemplate::factory()->create();

        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'visible_to_member' => true,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'issued_at' => now(),
        ], $attrs));
    }
}
