<?php

namespace App\Events;

use App\Models\MembershipRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired the moment an applicant submits a membership request — from EITHER the
 * web registration wizard (RegistrationService::completeProfile) or the
 * mobile/API application path (MembershipApplicationService::createApplication).
 *
 * Carries the freshly-created MembershipRequest so the listener can address the
 * "Application received" acknowledgement to the applicant. This is the receipt
 * of the application; the later approve/reject verdict travels on
 * MembershipRequestStatusChanged — the two are distinct, like
 * BusinessListingSubmitted vs BusinessListingApproved.
 */
class MembershipRequestSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public MembershipRequest $membershipRequest,
    ) {}
}
