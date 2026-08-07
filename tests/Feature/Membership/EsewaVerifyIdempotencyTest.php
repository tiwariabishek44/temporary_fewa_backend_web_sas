<?php

namespace Tests\Feature\Membership;

use App\Http\Controllers\Api\V1\Payments\EsewaController;
use App\Models\AdminUser;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\EsewaGatewayService;
use App\Services\Payments\InvoiceService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fix 1 (idempotency) + Fix 3 (verify guard) for the eSewa callback.
 *
 * verify() is exercised end-to-end with a FAKE EsewaGatewayService (real
 * signature/HTTP calls can't run from fixtures) so the controller's own
 * PaymentMethod lookup, idempotency guard, locked credit transaction, and
 * onboarding all run against real models. The tenant schema now allows the
 * 'esewa' driver (2026_06_19 enum widening), so an active eSewa method exists.
 */
class EsewaVerifyIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build a verify()-ready controller whose gateway calls are faked to a
     * COMPLETE, verified result for the given transaction uuid.
     *
     * $duringVerifyTransaction runs INSIDE the faked server-to-server call —
     * i.e. after verify()'s pre-lock idempotency read but before it opens the
     * credit transaction — so a test can simulate a concurrent callback that
     * mutates the row in that exact window.
     */
    private function controller(string $uuid, ?\Closure $duringVerifyTransaction = null): EsewaController
    {
        $fakeGateway = new class extends EsewaGatewayService
        {
            public string $uuid = '';

            /** @var \Closure|null */
            public $duringVerifyTransaction = null;

            public function verifyCallback(string $base64Data, PaymentMethod $paymentMethod): array
            {
                return [
                    'verified' => true,
                    'status' => 'COMPLETE',
                    'transaction_code' => 'TC-1',
                    'transaction_uuid' => $this->uuid,
                    'total_amount' => 0.0,
                ];
            }

            public function verifyTransaction(string $transactionUuid, float $totalAmount, PaymentMethod $paymentMethod): array
            {
                if ($this->duringVerifyTransaction !== null) {
                    ($this->duringVerifyTransaction)();
                }

                return ['verified' => true, 'status' => 'COMPLETE', 'ref_id' => 'REF-1'];
            }
        };
        $fakeGateway->uuid = $uuid;
        $fakeGateway->duringVerifyTransaction = $duringVerifyTransaction;

        return new EsewaController(
            $fakeGateway,
            app(InvoiceService::class),
            app(MembershipOnboardingService::class),
        );
    }

    private function esewaMethod(): PaymentMethod
    {
        return PaymentMethod::query()->firstOrCreate(
            ['code' => 'esewa'],
            [
                'driver' => PaymentMethod::DRIVER_ESEWA,
                'name_en' => 'eSewa',
                'name_ne' => null,
                'instructions_en' => null,
                'instructions_ne' => null,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 2,
                'config' => ['environment' => 'test'],
            ]
        );
    }

    private function issuedInvoiceFor(MembershipRequest $request, PaymentMethod $method): Invoice
    {
        return app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $method,
            amountNpr: 2500.00,
            dueAt: now()->addDays(7),
            issuedBy: AdminUser::factory()->create()->id,
        );
    }

    private function pendingEsewaPayment(Invoice $invoice, User $user, string $uuid): Payment
    {
        return $invoice->payments()->create([
            'payment_method_id' => $invoice->payment_method_id,
            'method' => Payment::METHOD_GATEWAY_CARD,
            'source' => Payment::SOURCE_GATEWAY,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'esewa',
            'txn_ref' => $uuid,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
        ]);
    }

    private function verifyRequest(): Request
    {
        // The `data` blob content is irrelevant — the fake gateway ignores it —
        // it only needs to be non-empty so verify() doesn't short-circuit.
        return Request::create('http://localhost/api/v1/payments/esewa/verify?data=x&type=success', 'GET');
    }

    public function test_second_verify_with_same_txn_ref_does_not_double_credit(): void
    {
        $method = $this->esewaMethod();
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        $invoice = $this->issuedInvoiceFor($request, $method);
        $uuid = 'INV-'.$invoice->id.'-'.uniqid();
        $payment = $this->pendingEsewaPayment($invoice, $user, $uuid);

        $controller = $this->controller($uuid);

        // First callback: credits + onboards.
        $controller->verify($this->verifyRequest());

        $this->assertSame(Payment::STATUS_SUCCEEDED, $payment->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame('approved', $request->fresh()->status);

        $member = Member::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($member, 'awaiting_payment request must onboard on verified payment.');
        $this->assertTrue($user->fresh()->is_member);

        // Second (replayed) callback with the SAME txn_ref: clean no-op.
        $controller->verify($this->verifyRequest());

        // Still exactly ONE succeeded payment — no double credit.
        $this->assertSame(
            1,
            Payment::query()->where('invoice_id', $invoice->id)->where('status', Payment::STATUS_SUCCEEDED)->count(),
            'A replayed callback must not create a second successful payment.'
        );

        // Still exactly ONE member — no double onboarding.
        $this->assertSame(
            1,
            Member::query()->where('user_id', $user->id)->count(),
            'A replayed callback must not onboard the member twice.'
        );

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_locked_recheck_no_ops_when_racing_callback_credits_mid_verify(): void
    {
        // Exercises the IN-TRANSACTION locked re-check (not just the pre-lock
        // early-return): the payment is PENDING when verify() reads it, then a
        // racing callback flips it to SUCCEEDED during the S2S call — after the
        // pre-lock read but before the credit transaction acquires the row lock.
        // The locked re-check must see SUCCEEDED and no-op (no second credit).
        $method = $this->esewaMethod();
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        $invoice = $this->issuedInvoiceFor($request, $method);
        $uuid = 'INV-'.$invoice->id.'-'.uniqid();
        $payment = $this->pendingEsewaPayment($invoice, $user, $uuid);

        // The racing callback (simulated) only flips the payment row to
        // SUCCEEDED in the pre-lock/lock window; it does not itself onboard.
        $controller = $this->controller($uuid, function () use ($payment): void {
            Payment::whereKey($payment->getKey())->update([
                'status' => Payment::STATUS_SUCCEEDED,
                'reviewed_at' => now(),
                'review_notes' => 'Credited by racing callback (test).',
            ]);
        });

        $controller->verify($this->verifyRequest());

        // Still exactly ONE succeeded payment — our verify() did not add a second.
        $this->assertSame(
            1,
            Payment::query()->where('invoice_id', $invoice->id)->where('status', Payment::STATUS_SUCCEEDED)->count(),
        );

        // Our verify() took the locked no-op branch: it did NOT mark the invoice
        // paid and did NOT onboard (the racing callback owns those steps).
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);
        $this->assertNull(Member::query()->where('user_id', $user->id)->first());
    }

    public function test_verify_does_not_resurrect_a_voided_invoice(): void
    {
        // Fix 1 (money-state): an admin voids the invoice (wrong amount /
        // duplicate) while the request stays approved; a still-pending eSewa
        // callback must NOT erase the void, flip the invoice to PAID, or onboard.
        $method = $this->esewaMethod();
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'pending',
        ]);

        $invoice = $this->issuedInvoiceFor($request, $method);
        $uuid = 'INV-'.$invoice->id.'-'.uniqid();
        $payment = $this->pendingEsewaPayment($invoice, $user, $uuid);

        // Admin voids the invoice after the payment was initiated.
        app(InvoiceService::class)->void($invoice->fresh(), 'Wrong amount');
        $this->assertSame(Invoice::STATUS_VOID, $invoice->fresh()->status);

        $this->controller($uuid)->verify($this->verifyRequest());

        // The void is intact, the invoice is NOT paid, and nobody was onboarded.
        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_VOID, $invoice->status, 'A voided invoice must not be resurrected to PAID.');
        $this->assertNotNull($invoice->voided_at, 'voided_at must be preserved.');
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertNull(Member::query()->where('user_id', $user->id)->first());
        $this->assertFalse($user->fresh()->is_member);
    }

    public function test_verify_does_not_credit_when_request_no_longer_payable(): void
    {
        // Fix 3: if the linked request was rejected after the payment was
        // initiated, a late verified callback must NOT credit or onboard.
        $method = $this->esewaMethod();
        $user = User::factory()->create(['is_member' => false]);
        $type = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
        ]);

        $invoice = $this->issuedInvoiceFor($request, $method);
        $uuid = 'INV-'.$invoice->id.'-'.uniqid();
        $payment = $this->pendingEsewaPayment($invoice, $user, $uuid);

        // Admin rejects the request after the payment was initiated.
        $request->forceFill(['status' => 'rejected', 'status_changed_at' => now()])->save();

        $this->controller($uuid)->verify($this->verifyRequest());

        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status, 'Payment must not succeed for a rejected request.');
        $this->assertNotSame(Invoice::STATUS_PAID, $invoice->fresh()->status, 'Invoice must not be marked paid.');
        $this->assertNull(Member::query()->where('user_id', $user->id)->first(), 'No member may be onboarded for a rejected request.');
        $this->assertFalse($user->fresh()->is_member);
    }
}
