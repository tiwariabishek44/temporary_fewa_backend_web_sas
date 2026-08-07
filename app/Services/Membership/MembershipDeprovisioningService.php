<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use Illuminate\Database\DatabaseManager;

class MembershipDeprovisioningService
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    /**
     * Revoke the membership tied to a rejected request: deactivate the Member,
     * cancel any active/pending term, and reset the User flags so the mobile
     * app stops reporting an active member and `canApplyForMembership` unblocks.
     *
     * Idempotent — calling it when nothing is provisioned (no Member, or
     * already revoked) is a no-op.
     */
    public function handle(MembershipRequest $request): ?Member
    {
        $request->loadMissing(['user.member.memberships']);

        $user = $request->user;
        $member = $user?->member;

        if (! $user || ! $member) {
            return null;
        }

        $this->db->transaction(function () use ($user, $member): void {
            Membership::query()
                ->where('member_id', $member->id)
                ->whereIn('status', ['active', 'pending'])
                ->update(['status' => 'cancelled']);

            $member->forceFill(['is_active' => false])->save();

            $user->forceFill([
                'is_member' => false,
                'membership_application_status' => null,
            ])->save();
        });

        return $member->fresh();
    }
}
