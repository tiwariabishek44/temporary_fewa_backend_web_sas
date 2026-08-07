<?php

namespace Tests\Feature\Notifications;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Payments\InvoiceService;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * C2 — single-delivery guarantee for the awaiting_payment invoice issuance.
 *
 * The admin issues an applicant invoice via the Livewire RequestPayments::createInvoice
 * path, which delegates to InvoiceService::issueForRequest (firing InvoiceIssued) and
 * directly forceFills status=awaiting_payment WITHOUT dispatching
 * MembershipRequestStatusChanged. So the SINGLE source of truth for the "invoice issued,
 * pay now" message on this path is SendInvoiceIssuedNotification (type=invoice_issued).
 *
 * These tests lock that invariant: exactly ONE pay-bound notification on issuance (no
 * double-notify, no zero), the link is applicant-aware, and the amount is rendered from
 * the real amount_npr column (not the non-existent total_amount_npr accessor that
 * previously rendered NPR 0.00). A guard test confirms member/renewal invoices keep the
 * member-gated /invoices/{id} link and still notify.
 */
class AwaitingPaymentNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        Settings::flushCache();
    }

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

    /**
     * Mirror of RequestPayments::createInvoice for an applicant: issue the invoice
     * (fires InvoiceIssued) then flip the request to awaiting_payment exactly as the
     * Livewire component does. We drive the service directly because the Livewire
     * component requires admin-guard + tenant context unavailable in the test harness.
     */
    private function issueApplicantInvoice(User $applicant): Invoice
    {
        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $applicant->id,
            'membership_type_id' => $type->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $invoice = app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $this->paymentMethod(),
            amountNpr: 1500.00,
            dueAt: now()->addDays(7),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: AdminUser::factory()->create()->id,
        );

        // Same forceFill RequestPayments::createInvoice runs after issuing — note it
        // does NOT dispatch MembershipRequestStatusChanged.
        $request->forceFill([
            'payment_status' => 'pending',
            'status' => 'awaiting_payment',
            'awaiting_payment_at' => now(),
            'status_changed_at' => now(),
        ])->save();

        return $invoice;
    }

    public function test_issuing_applicant_invoice_creates_exactly_one_pay_bound_notification(): void
    {
        $applicant = User::factory()->create(['is_member' => false]);

        $invoice = $this->issueApplicantInvoice($applicant);

        $notifications = Notification::query()
            ->where('user_id', $applicant->id)
            ->get();

        // Exactly ONE — no double-notify between invoice_issued and a status event,
        // and not zero.
        $this->assertCount(1, $notifications, 'applicant must receive exactly one issuance notification');

        $notification = $notifications->first();
        $this->assertSame('invoice_issued', $notification->type);

        // Pay-bound + applicant-aware: the link must route to the applicant pay flow,
        // NOT the member-gated /invoices/{id} which 403s for a not-yet-member.
        $this->assertSame('/membership/application/invoice', $notification->link);

        // Body invites payment.
        $this->assertStringContainsString('pay', strtolower($notification->body_en));
    }

    public function test_applicant_notification_renders_real_amount_not_zero(): void
    {
        // Regression: the listener read $invoice->total_amount_npr (no such column /
        // accessor), so every invoice notification rendered "NPR 0.00". The real
        // column is amount_npr.
        $applicant = User::factory()->create(['is_member' => false]);

        $this->issueApplicantInvoice($applicant);

        $notification = Notification::query()->where('user_id', $applicant->id)->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('1,500.00', $notification->body_en);
        $this->assertStringNotContainsString('0.00.', $notification->body_en);
    }

    public function test_member_renewal_invoice_keeps_member_link_and_still_notifies(): void
    {
        // Guard against regressing the member/renewal path: a member's invoice keeps the
        // member-gated /invoices/{id} link (the mobile member invoice screen) and still
        // fires exactly one invoice_issued notification.
        $memberUser = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $memberUser->id]);

        $type = MembershipType::factory()->create();
        $request = MembershipRequest::factory()->create([
            'user_id' => $memberUser->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'pending',
        ]);

        $invoice = app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $this->paymentMethod(),
            amountNpr: 2000.00,
            dueAt: now()->addDays(7),
            notes: null,
            memberId: $member->id,
            membershipTermId: null,
            invoiceType: 'renewal',
            issuedBy: AdminUser::factory()->create()->id,
        );

        $notifications = Notification::query()->where('user_id', $memberUser->id)->get();

        $this->assertCount(1, $notifications, 'member must receive exactly one issuance notification');

        $notification = $notifications->first();
        $this->assertSame('invoice_issued', $notification->type);
        $this->assertSame("/invoices/{$invoice->id}", $notification->link);
        $this->assertStringContainsString('2,000.00', $notification->body_en);
    }
}
