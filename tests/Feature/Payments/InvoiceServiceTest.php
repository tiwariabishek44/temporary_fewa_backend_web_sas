<?php

namespace Tests\Feature\Payments;

use App\Models\AdminUser;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\InvoiceService;
use App\Services\Payments\ManualSlipService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class InvoiceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_as_paid_links_member_and_creates_admin_override_payment(): void
    {
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);

        $invoice = $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 1500.00,
            dueAt: now()->addDays(7),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: $admin->id
        );

        $this->assertNull($invoice->member_id);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $invoice = $invoiceService->markAsPaid($invoice->fresh(), $admin, 'Manual override payment');
        $invoice->load('payments', 'membershipRequest');

        $this->assertEquals($member->id, $invoice->member_id);
        $this->assertCount(1, $invoice->payments);

        $payment = $invoice->payments->first();
        $this->assertEquals(Payment::STATUS_SUCCEEDED, $payment->status);
        $this->assertEquals(Payment::METHOD_ADMIN_OVERRIDE, $payment->method);
        $this->assertEquals(Payment::SOURCE_ADMIN_OVERRIDE, $payment->source);
        $this->assertEquals($admin->id, $payment->reviewed_by);
        $this->assertEquals('Manual override payment', $payment->review_notes);

        $this->assertSame('paid', $invoice->membershipRequest->fresh()->payment_status);
    }

    public function test_manual_slip_approval_does_not_duplicate_payments(): void
    {
        Storage::fake('private');
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 2000.00,
            dueAt: now()->addDays(5),
            notes: null,
            memberId: $member->id,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: $admin->id
        );

        /** @var ManualSlipService $manualSlipService */
        $manualSlipService = app(ManualSlipService::class);
        $slip = UploadedFile::fake()->image('slip.jpg');

        $payment = $manualSlipService->submitSlip($invoice->fresh(), $slip, $user->id);
        $this->assertEquals(Payment::STATUS_PENDING_REVIEW, $payment->status);

        $manualSlipService->approve($payment->fresh(), $admin, 'Looks good');

        $invoice->refresh();
        $this->assertEquals(Payment::STATUS_SUCCEEDED, $invoice->payments()->first()->status);
        $this->assertCount(1, $invoice->payments);
    }

    public function test_mark_as_paid_refuses_to_resurrect_a_voided_invoice(): void
    {
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'pending',
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);

        $invoice = $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 1500.00,
            dueAt: now()->addDays(7),
            issuedBy: $admin->id,
        );

        $invoiceService->void($invoice->fresh(), 'Wrong amount');
        $this->assertSame(\App\Models\Invoice::STATUS_VOID, $invoice->fresh()->status);

        // markAsPaid must be a no-op on a VOID invoice: no PAID flip, no cleared
        // voided_at/voided_reason, and no override payment minted.
        $result = $invoiceService->markAsPaid($invoice->fresh(), $admin, 'Should not apply');

        $this->assertSame(\App\Models\Invoice::STATUS_VOID, $result->status);
        $fresh = $invoice->fresh();
        $this->assertSame(\App\Models\Invoice::STATUS_VOID, $fresh->status);
        $this->assertNotNull($fresh->voided_at, 'voided_at must be preserved.');
        $this->assertSame('Wrong amount', $fresh->voided_reason);
        $this->assertCount(0, $fresh->payments()->get(), 'No payment may be minted for a voided invoice.');
    }

    public function test_manual_slip_approve_refuses_a_voided_invoice(): void
    {
        Storage::fake('private');
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 2000.00,
            dueAt: now()->addDays(5),
            memberId: $member->id,
            issuedBy: $admin->id,
        );

        /** @var ManualSlipService $manualSlipService */
        $manualSlipService = app(ManualSlipService::class);
        $payment = $manualSlipService->submitSlip($invoice->fresh(), UploadedFile::fake()->image('slip.jpg'), $user->id);
        $this->assertEquals(Payment::STATUS_PENDING_REVIEW, $payment->status);

        // Admin voids the invoice before reviewing the pending slip.
        $invoiceService->void($invoice->fresh(), 'Wrong amount');
        $this->assertSame(\App\Models\Invoice::STATUS_VOID, $invoice->fresh()->status);

        // Approving the slip against the voided invoice must be refused.
        try {
            $manualSlipService->approve($payment->fresh(), $admin, 'looks fine');
            $this->fail('Expected ValidationException when approving a slip against a voided invoice.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('invoice', $e->errors());
        }

        // No credit happened: payment stays pending, invoice stays VOID, and no
        // SUCCEEDED payment exists against it.
        $this->assertSame(Payment::STATUS_PENDING_REVIEW, $payment->fresh()->status);
        $this->assertSame(\App\Models\Invoice::STATUS_VOID, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->voided_at);
        $this->assertSame(
            0,
            Payment::query()->where('invoice_id', $invoice->id)->where('status', Payment::STATUS_SUCCEEDED)->count(),
        );
    }

    public function test_membership_onboarding_links_existing_invoices(): void
    {
        $admin = AdminUser::factory()->create();
        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);

        $invoice = $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 2500.00,
            dueAt: now()->addDays(3),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: $admin->id
        );

        $this->assertNull($invoice->member_id);

        /** @var MembershipOnboardingService $onboarding */
        $onboarding = app(MembershipOnboardingService::class);
        $onboarding->handle($request->fresh(), $admin);

        $invoice->refresh();
        $this->assertNotNull($invoice->member_id);
        $this->assertEquals($invoice->member_id, $invoice->member?->id);
    }
}
