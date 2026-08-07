<?php

namespace Tests\Feature\Membership;

use App\Http\Controllers\Api\V1\Payments\EsewaController;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\EsewaGatewayService;
use App\Services\Payments\InvoiceService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Security gate for eSewa payment auto-approval.
 *
 * The bug: a verified eSewa payment used to force-approve ANY non-approved
 * membership request (including an unreviewed `pending_review` self-service
 * application), bypassing manual admin review and onboarding the user.
 *
 * The fix lives in EsewaController::applyMembershipPayment() — the exact
 * branch that runs inside EsewaController::verify()'s success transaction.
 *
 * Why we test the extracted method instead of the full verify() HTTP/controller
 * flow: verify() first looks up the eSewa PaymentMethod via
 * `where('driver','esewa')`, but the tenant `payment_methods.driver` column is
 * an enum that only allows ['manual_slip','gateway'] (verified against the live
 * tenant schema dump). MySQL rejects an 'esewa' row (Data truncated for column
 * 'driver'), so the controller's own configuration lookup returns null and
 * verify() short-circuits before the onboarding branch — making its success
 * path unreachable from fixtures without diverging the schema from production.
 * `applyMembershipPayment()` contains the verbatim three-way decision verify()
 * executes; testing it directly exercises the identical security logic.
 * (The eSewa initiate/verify HTTP leg itself is verified by live curl on
 * ncda.fewaoms.com, per the existing ApplicantPaymentTest note.)
 */
class EsewaApprovalGateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build a controller whose protected applyMembershipPayment() is callable.
     * Dependencies are resolved from the container so the REAL
     * MembershipOnboardingService runs (it is what decides whether a Member is
     * actually created via its own shouldOnboard() guard).
     */
    private function controller(): EsewaController
    {
        return new class(
            app(EsewaGatewayService::class),
            app(InvoiceService::class),
            app(MembershipOnboardingService::class),
        ) extends EsewaController {
            public function runApplyMembershipPayment(MembershipRequest $request): void
            {
                $this->applyMembershipPayment($request);
            }
        };
    }

    private function membershipType(): MembershipType
    {
        // period_months > 0 so onboarding can mint a real term + member code.
        return MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);
    }

    /**
     * (a) Unreviewed self-service application (pending_review): a verified
     * payment must record the payment WITHOUT approving the request and WITHOUT
     * onboarding the user. This is the security regression the fix closes.
     */
    public function test_pending_review_payment_does_not_auto_approve_or_onboard(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = $this->membershipType();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $this->controller()->runApplyMembershipPayment($request->fresh());

        $fresh = $request->fresh();

        // Payment is recorded...
        $this->assertSame('paid', $fresh->payment_status);

        // ...but status stays pending_review — NOT auto-approved.
        $this->assertSame('pending_review', $fresh->status);

        // And NO member was created — the application still awaits admin review.
        $this->assertDatabaseMissing('members', ['user_id' => $user->id]);
        $this->assertNull(Member::query()->where('user_id', $user->id)->first());
        $this->assertFalse($user->fresh()->is_member);
    }

    /**
     * (b) Admin-issued invoice (awaiting_payment): the admin already reviewed
     * and issued the invoice, so a verified payment completes onboarding —
     * status becomes approved and a Member is created.
     */
    public function test_awaiting_payment_payment_approves_and_onboards(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = $this->membershipType();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        $this->controller()->runApplyMembershipPayment($request->fresh());

        $fresh = $request->fresh();

        $this->assertSame('paid', $fresh->payment_status);
        $this->assertSame('approved', $fresh->status);

        // Member IS created and active.
        $member = Member::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($member, 'awaiting_payment request must onboard a member on payment.');
        $this->assertTrue($member->is_active);
        $this->assertTrue($user->fresh()->is_member);
    }

    /**
     * (c) Already approved before payment (e.g. auto-approve types approve at
     * submission): a verified payment marks paid and onboards via the unchanged
     * first branch.
     */
    public function test_already_approved_payment_onboards(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = $this->membershipType();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'pending',
        ]);

        $this->controller()->runApplyMembershipPayment($request->fresh());

        $fresh = $request->fresh();

        $this->assertSame('paid', $fresh->payment_status);
        $this->assertSame('approved', $fresh->status);

        $member = Member::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($member, 'already-approved request must onboard a member on payment.');
        $this->assertTrue($member->is_active);
        $this->assertTrue($user->fresh()->is_member);
    }
}
