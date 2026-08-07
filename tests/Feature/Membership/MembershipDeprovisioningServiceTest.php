<?php

namespace Tests\Feature\Membership;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Membership\MembershipDeprovisioningService;
use App\Services\Membership\MembershipOnboardingService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipDeprovisioningServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Onboard a member through the normal activation path so the test starts
     * from a realistic "approved + onboarded" state — same shape the bug
     * report describes when a previously-approved request is being rejected.
     */
    private function onboardedRequest(): MembershipRequest
    {
        $type = MembershipType::factory()->create([
            'code_numeric' => '70',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        app(MembershipOnboardingService::class)->handle(
            $request->fresh(),
            AdminUser::factory()->create()
        );

        return $request->fresh();
    }

    public function test_it_deactivates_member_cancels_active_term_and_resets_user_flags(): void
    {
        $request = $this->onboardedRequest();
        $user = User::query()->findOrFail($request->user_id);

        // Sanity: starting from a true "approved + active" state.
        $this->assertTrue($user->is_member);
        $member = Member::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($member->is_active);
        $this->assertSame('active', $member->memberships()->latest('id')->value('status'));

        // Simulate the admin flipping the request to rejected before calling
        // the deprovisioning service (the Livewire layer is responsible for
        // the status flip; this service handles the side-effects).
        $request->update(['status' => 'rejected']);

        app(MembershipDeprovisioningService::class)->handle($request->fresh());

        $member->refresh();
        $user->refresh();

        $this->assertFalse($member->is_active, 'Member must be deactivated on reject.');
        $this->assertFalse($user->is_member, 'User.is_member must be reset so re-apply unblocks.');
        $this->assertNull($user->membership_application_status, 'Application status must be cleared on reject.');
        $this->assertSame(
            'cancelled',
            $member->memberships()->latest('id')->value('status'),
            'Active membership term must be cancelled on reject.'
        );
    }

    public function test_it_is_idempotent_on_repeated_calls(): void
    {
        // Re-running the deprovisioning service must be a safe no-op:
        // queue retries, double-clicks on the admin save button, and
        // observers that might one day re-fire all need to be harmless.
        $request = $this->onboardedRequest();
        $request->update(['status' => 'rejected']);

        $service = app(MembershipDeprovisioningService::class);
        $service->handle($request->fresh());
        $service->handle($request->fresh());

        $user = User::query()->findOrFail($request->user_id);
        $member = Member::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertFalse($member->is_active);
        $this->assertFalse($user->is_member);
        // Only one term existed, and it is still cancelled — no duplicates.
        $this->assertSame(1, $member->memberships()->count());
        $this->assertSame('cancelled', $member->memberships()->value('status'));
    }

    public function test_it_is_a_no_op_when_no_member_row_exists(): void
    {
        // Reject before approval: no Member was provisioned, so there's
        // nothing to revoke. Service must not crash and must not create
        // a stub Member row just to flip is_active=false on it.
        $type = MembershipType::factory()->create(['code_numeric' => '72']);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $type->id,
            'status' => 'rejected',
            'payment_status' => 'pending',
        ]);

        $result = app(MembershipDeprovisioningService::class)->handle($request->fresh());

        $this->assertNull($result);
        $this->assertDatabaseMissing('members', ['user_id' => $request->user_id]);
        $this->assertFalse(User::query()->findOrFail($request->user_id)->is_member);
    }
}
