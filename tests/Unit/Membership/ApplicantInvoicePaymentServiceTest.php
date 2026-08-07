<?php

namespace Tests\Unit\Membership;

use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Membership\ApplicantInvoicePaymentService;
use App\Services\Payments\InvoiceService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApplicantInvoicePaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private function paymentMethod(): PaymentMethod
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

    private function issueInvoice(MembershipRequest $request, float $amount = 1500.00): Invoice
    {
        return app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $this->paymentMethod(),
            amountNpr: $amount,
            dueAt: now()->addDays(7),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: AdminUser::factory()->create()->id,
        );
    }

    private function awaitingPaymentRequest(User $user): MembershipRequest
    {
        $type = MembershipType::factory()->create();

        return MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);
    }

    public function test_returns_null_without_current_application(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertNull($svc->currentPayableInvoice($user));
    }

    public function test_returns_null_when_current_application_has_no_issued_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentRequest($user); // no invoice issued

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertNull($svc->currentPayableInvoice($user));
    }

    public function test_returns_issued_invoice_for_awaiting_payment_request(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->awaitingPaymentRequest($user);
        $invoice = $this->issueInvoice($request);

        $svc = app(ApplicantInvoicePaymentService::class);
        $resolved = $svc->currentPayableInvoice($user);

        $this->assertNotNull($resolved);
        $this->assertSame($invoice->id, $resolved->id);
    }

    public function test_returns_latest_issued_invoice_when_multiple(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->awaitingPaymentRequest($user);

        $first = $this->issueInvoice($request, 1000.00);
        // Make the second invoice strictly later.
        $first->forceFill(['issued_at' => now()->subDay()])->save();
        $second = $this->issueInvoice($request, 2000.00);

        $svc = app(ApplicantInvoicePaymentService::class);
        $resolved = $svc->currentPayableInvoice($user);

        $this->assertNotNull($resolved);
        $this->assertSame($second->id, $resolved->id);
    }

    public function test_ignores_paid_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->awaitingPaymentRequest($user);
        $invoice = $this->issueInvoice($request);
        $invoice->forceFill(['status' => Invoice::STATUS_PAID, 'paid_at' => now()])->save();

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertNull($svc->currentPayableInvoice($user));
    }

    public function test_assert_owned_payable_returns_the_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->awaitingPaymentRequest($user);
        $invoice = $this->issueInvoice($request);

        $svc = app(ApplicantInvoicePaymentService::class);
        $resolved = $svc->assertOwnedPayable($user, $invoice->id);

        $this->assertSame($invoice->id, $resolved->id);
    }

    public function test_assert_owned_payable_rejects_other_users_invoice(): void
    {
        $owner = User::factory()->create(['is_member' => false]);
        $ownerRequest = $this->awaitingPaymentRequest($owner);
        $otherInvoice = $this->issueInvoice($ownerRequest);

        $stranger = User::factory()->create(['is_member' => false]);
        $this->awaitingPaymentRequest($stranger);

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->expectException(ModelNotFoundException::class);
        $svc->assertOwnedPayable($stranger, $otherInvoice->id);
    }

    public function test_assert_owned_payable_rejects_paid_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $request = $this->awaitingPaymentRequest($user);
        $invoice = $this->issueInvoice($request);
        $invoice->forceFill(['status' => Invoice::STATUS_PAID, 'paid_at' => now()])->save();

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->expectException(ModelNotFoundException::class);
        $svc->assertOwnedPayable($user, $invoice->id);
    }

    /**
     * FIX #4 — a non-payable request status must not expose its issued invoice
     * to the applicant pay endpoints. A rejected request whose invoice was
     * never voided (the shared deprovision/reject path does not void) would
     * otherwise be payable via the new endpoints and force-approved by verify.
     */
    public function test_returns_null_for_rejected_request_with_issued_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'rejected',
            'payment_status' => 'pending',
        ]);
        // Issue the invoice (it is left STATUS_ISSUED — reject does not void it).
        $invoice = $this->issueInvoice($request);

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertNull($svc->currentPayableInvoice($user));

        $this->expectException(ModelNotFoundException::class);
        $svc->assertOwnedPayable($user, $invoice->id);
    }

    public function test_returns_null_for_needs_more_info_request_with_issued_invoice(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'needs_more_info',
            'payment_status' => 'pending',
        ]);
        $this->issueInvoice($request);

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertNull($svc->currentPayableInvoice($user));
    }

    public function test_returns_invoice_for_approved_request(): void
    {
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'pending',
        ]);
        $invoice = $this->issueInvoice($request);

        $svc = app(ApplicantInvoicePaymentService::class);

        $this->assertSame($invoice->id, $svc->currentPayableInvoice($user)?->id);
    }
}
