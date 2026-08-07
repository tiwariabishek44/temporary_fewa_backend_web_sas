<?php

namespace Tests\Unit\Membership;

use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Payments\InvoiceService;
use App\Support\Settings\Settings;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A6 — needs_more_info resubmit (update-in-place).
 *
 * When a user whose request sits at needs_more_info submits the apply flow again,
 * the SAME membership_requests row is updated and transitioned back to pending_review
 * (clearing needs_more_info_reason) — one request per user, no duplicate row.
 * canUserApply still blocks true duplicates for the other live statuses.
 */
class MembershipApplicationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep the apply flow frictionless for the resubmit semantics under test:
        // no documents, no payment, manual approval (so the resubmit stays
        // pending_review rather than auto-approving).
        AppSetting::query()->updateOrCreate(['key' => 'membership.require_documents'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_approval'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function freeType(): MembershipType
    {
        return MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
            'auto_approve' => false,
        ]);
    }

    private function submit(MembershipApplicationService $service, User $user, MembershipType $type): MembershipRequest
    {
        return $service->createApplication(
            user: $user,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
        );
    }

    public function test_needs_more_info_resubmit_updates_same_row_back_to_pending_review(): void
    {
        $service = app(MembershipApplicationService::class);
        $user = User::factory()->create(['is_member' => false, 'phone' => '9800000010']);
        $type = $this->freeType();

        $original = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'needs_more_info_reason' => 'Re-upload your photo',
            'payment_status' => 'not_required',
        ]);

        $resubmitted = $this->submit($service, $user, $type);

        // SAME row — no duplicate created.
        $this->assertSame($original->id, $resubmitted->id);
        $this->assertSame(1, MembershipRequest::query()->where('user_id', $user->id)->count());

        // Transitioned back to pending_review with the reason cleared.
        $fresh = $original->fresh();
        $this->assertSame('pending_review', $fresh->status);
        $this->assertNull($fresh->needs_more_info_reason);
    }

    public function test_canUserApply_still_blocks_a_pending_review_duplicate(): void
    {
        $service = app(MembershipApplicationService::class);
        $user = User::factory()->create(['is_member' => false, 'phone' => '9800000011']);
        $type = $this->freeType();

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'not_required',
        ]);

        $this->assertFalse($service->canUserApply($user));

        $this->expectException(ValidationException::class);
        $this->submit($service, $user, $type);
    }

    public function test_fresh_applicant_with_no_request_creates_a_new_row(): void
    {
        $service = app(MembershipApplicationService::class);
        $user = User::factory()->create(['is_member' => false, 'phone' => '9800000012']);
        $type = $this->freeType();

        $this->assertTrue($service->canUserApply($user));

        $request = $this->submit($service, $user, $type);

        $this->assertSame('pending_review', $request->status);
        $this->assertSame(1, MembershipRequest::query()->where('user_id', $user->id)->count());
    }

    /**
     * FIX #3 — on resubmit, users.membership_application_status must be reset
     * to the canonical in-review value 'pending' (User::userType() maps that to
     * 'applicant'), matching a fresh application — not left stale.
     */
    public function test_resubmit_resets_user_membership_application_status_to_pending(): void
    {
        $service = app(MembershipApplicationService::class);
        $user = User::factory()->create([
            'is_member' => false,
            'phone' => '9800000013',
            'membership_application_status' => 'needs_more_info',
        ]);
        $type = $this->freeType();

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'needs_more_info_reason' => 'Re-upload your photo',
            'payment_status' => 'not_required',
        ]);

        $this->submit($service, $user, $type);

        $this->assertSame('pending', $user->fresh()->membership_application_status);
        $this->assertSame('applicant', $user->fresh()->userType());
    }

    /**
     * FIX #1 — when payment IS required, a needs_more_info request that already
     * has a live ISSUED invoice must NOT accumulate a SECOND live invoice on
     * resubmit. The original is voided (or reused); the invariant is "at most
     * one live (issued/draft) invoice per request".
     */
    public function test_payment_required_resubmit_keeps_exactly_one_live_invoice(): void
    {
        // Enable payment for this scenario (setUp disabled it for the others).
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => true]);
        Settings::flushCache();

        $this->paidPaymentMethod();

        $service = app(MembershipApplicationService::class);
        $user = User::factory()->create(['is_member' => false, 'phone' => '9800000014']);
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1500,
            'auto_approve' => false,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'needs_more_info_reason' => 'Re-upload your photo',
            'payment_status' => 'pending',
        ]);

        // Seed an existing live ISSUED invoice on the row (simulating the
        // invoice from the first submission that admin sent back).
        $originalInvoice = app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $this->paidPaymentMethod(),
            amountNpr: 1500.00,
        );
        $this->assertSame(Invoice::STATUS_ISSUED, $originalInvoice->fresh()->status);

        $resubmitted = $this->submit($service, $user, $type);

        // SAME row reused — no duplicate request.
        $this->assertSame($request->id, $resubmitted->id);

        // Exactly ONE live (issued) invoice remains for the request.
        $liveIssued = $resubmitted->invoices()->where('status', Invoice::STATUS_ISSUED)->count();
        $this->assertSame(1, $liveIssued, 'resubmit must not create a duplicate live invoice');

        // The original invoice was voided (not left live).
        $this->assertSame(Invoice::STATUS_VOID, $originalInvoice->fresh()->status);

        // No live DRAFT invoices either — at most one live invoice total.
        $liveDraft = $resubmitted->invoices()->where('status', Invoice::STATUS_DRAFT)->count();
        $this->assertSame(0, $liveDraft);
    }

    private function paidPaymentMethod(): PaymentMethod
    {
        return PaymentMethod::query()->firstOrCreate(
            ['code' => 'manual'],
            [
                'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
                'name_en' => 'Manual',
                'name_ne' => null,
                'instructions_en' => null,
                'instructions_ne' => null,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 1,
                'config' => [],
            ]
        );
    }
}
