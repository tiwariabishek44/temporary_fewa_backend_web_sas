<?php

namespace App\Listeners;

use App\Events\InvoiceIssued;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendInvoiceIssuedNotification implements ShouldQueue
{
    /**
     * Applicant pay flow deep-link. The mobile NotificationRouter maps this to
     * GET /membership/application/invoice -> pay, NOT the member-gated /invoices
     * which 403s for a not-yet-member applicant.
     */
    private const APPLICANT_PAY_LINK = '/membership/application/invoice';

    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(InvoiceIssued $event): void
    {
        $invoice = $event->invoice;
        $request = $invoice->membershipRequest;
        $userId = $request?->user_id;

        if (! $userId) {
            return;
        }

        // amount_npr is the real column; the previous `total_amount_npr` was neither a
        // column nor an accessor and silently rendered "NPR 0.00" on every invoice.
        $amount = number_format((float) $invoice->amount_npr, 2);

        // C2 single-source-of-truth: this listener is the ONE notification fired when an
        // applicant invoice is issued via RequestPayments::createInvoice (that path does
        // NOT dispatch MembershipRequestStatusChanged, so there is no double-notify).
        // Make the link applicant-aware: a not-yet-member applicant routes to the
        // applicant pay flow; an existing member keeps the member invoice screen.
        $request->loadMissing('user');
        $isApplicant = $request->user !== null && ! $request->user->is_member;
        $link = $isApplicant ? self::APPLICANT_PAY_LINK : "/invoices/{$invoice->id}";

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'invoice_issued',
            'title_en' => 'Invoice Generated',
            'title_ne' => 'बीजक उत्पन्न',
            'body_en' => "An invoice of NPR {$amount} has been generated. Please pay to activate your membership.",
            'body_ne' => "NPR {$amount} को बीजक उत्पन्न गरिएको छ। कृपया आफ्नो सदस्यता सक्रिय गर्न भुक्तानी गर्नुहोस्।",
            'link' => $link,
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH
                | NotificationDispatcher::CHANNEL_SMS
                | NotificationDispatcher::CHANNEL_EMAIL,
            // Stable machine keys so the mobile NotificationRouter can branch to the
            // applicant pay flow vs the member invoice screen without parsing the link.
            'data' => [
                'event' => 'invoice_issued',
                'invoice_id' => $invoice->id,
                'request_id' => $request->id,
                'is_applicant' => $isApplicant,
            ],
        ]);
    }
}
