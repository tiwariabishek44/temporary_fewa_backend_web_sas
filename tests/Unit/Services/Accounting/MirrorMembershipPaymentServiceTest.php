<?php

namespace Tests\Unit\Services\Accounting;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Accounting\MirrorMembershipPaymentService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MirrorMembershipPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): MirrorMembershipPaymentService
    {
        return app(MirrorMembershipPaymentService::class);
    }

    private function makeMembershipCategory(): AccountingCategory
    {
        return AccountingCategory::factory()->membershipIncome()->create();
    }

    private function makePayment(array $attrs = []): Payment
    {
        $user = User::factory()->create(['is_member' => true]);
        $pm = PaymentMethod::create([
            'code' => 'm_'.uniqid(),
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);

        $invoice = Invoice::create([
            'membership_request_id' => $request->id,
            'payment_method_id' => $pm->id,
            'amount_npr' => 500.00,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'paid_at' => now(),
            'reference_no' => 'INV-TEST-'.uniqid(),
        ]);

        return Payment::create(array_merge([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $pm->id,
            'method' => Payment::METHOD_ADMIN_OVERRIDE,
            'source' => Payment::SOURCE_ADMIN_OVERRIDE,
            'amount_npr' => 500.00,
            'status' => Payment::STATUS_SUCCEEDED,
            'submitted_by' => $user->id,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
        ], $attrs));
    }

    public function test_mirror_creates_income_row_for_succeeded_payment(): void
    {
        $cat = $this->makeMembershipCategory();
        $payment = $this->makePayment();

        $mirror = $this->service()->mirror($payment);

        $this->assertNotNull($mirror);
        $this->assertSame(AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT, $mirror->source);
        $this->assertSame($payment->id, $mirror->source_payment_id);
        $this->assertSame($cat->id, $mirror->category_id);
        $this->assertSame('income', $mirror->type);
        $this->assertSame('500.00', $mirror->amount_npr);
    }

    public function test_mirror_is_idempotent(): void
    {
        $this->makeMembershipCategory();
        $payment = $this->makePayment();

        $first = $this->service()->mirror($payment);
        $second = $this->service()->mirror($payment);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_mirror_returns_null_when_category_missing(): void
    {
        // No category seeded.
        $payment = $this->makePayment();

        $mirror = $this->service()->mirror($payment);

        $this->assertNull($mirror);
        $this->assertSame(0, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_void_mirror_marks_existing_mirror_voided(): void
    {
        $this->makeMembershipCategory();
        $payment = $this->makePayment();
        $this->service()->mirror($payment);

        $voided = $this->service()->voidMirror($payment);

        $this->assertNotNull($voided);
        $this->assertNotNull($voided->voided_at);
        $this->assertSame('Source payment reversed', $voided->void_reason);
    }

    public function test_re_mirroring_a_reversed_payment_re_activates_the_mirror(): void
    {
        $this->makeMembershipCategory();
        $payment = $this->makePayment();
        $this->service()->mirror($payment);
        $this->service()->voidMirror($payment);

        $reactivated = $this->service()->mirror($payment);

        $this->assertNotNull($reactivated);
        $this->assertNull($reactivated->voided_at);
        $this->assertNull($reactivated->void_reason);
    }

    public function test_void_mirror_with_no_existing_mirror_is_noop(): void
    {
        $payment = $this->makePayment();

        $result = $this->service()->voidMirror($payment);

        $this->assertNull($result);
    }
}
