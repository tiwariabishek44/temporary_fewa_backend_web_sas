<?php

namespace App\Listeners;

use App\Events\MembershipRequestStatusChanged;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendMembershipStatusNotification implements ShouldQueue
{
    /**
     * Deep-link for pay-bound statuses. The mobile NotificationRouter maps this
     * to the applicant pay flow (GET /membership/application/invoice -> pay),
     * NOT the member-gated /invoices which would 403 for an applicant.
     */
    private const PAY_LINK = '/membership/application/invoice';

    private const STATUS_LINK = '/membership';

    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MembershipRequestStatusChanged $event): void
    {
        $request = $event->membershipRequest;
        $userId = $request->user_id;

        if (! $userId) {
            return;
        }

        $status = $event->newStatus;
        $reviewNotes = $this->cleanText($request->review_notes);
        $needsMoreInfoReason = $this->cleanText($request->needs_more_info_reason);

        $titleEn = 'Membership Request Status Updated';
        $titleNe = 'सदस्यता अनुरोध स्थिति अद्यावधिक';
        $bodyEn = "Your membership request status has been changed to: {$status}";
        $bodyNe = "तपाईंको सदस्यता अनुरोध स्थिति परिवर्तन भएको छ: {$status}";

        $channelMask = NotificationDispatcher::CHANNEL_IN_APP
            | NotificationDispatcher::CHANNEL_PUSH
            | NotificationDispatcher::CHANNEL_EMAIL;

        // Pay-bound when there is still an unpaid balance to settle.
        $awaitsPayment = ! in_array($request->payment_status, ['paid', 'not_required'], true);
        $link = self::STATUS_LINK;

        switch ($status) {
            case 'approved':
                $channelMask |= NotificationDispatcher::CHANNEL_SMS;

                if ($awaitsPayment) {
                    $titleEn = 'Membership Approved — Payment Required';
                    $titleNe = 'सदस्यता स्वीकृत — भुक्तानी आवश्यक';
                    $bodyEn = 'Your membership request has been approved! Please proceed with payment.';
                    $bodyNe = 'तपाईंको सदस्यता अनुरोध स्वीकृत भएको छ! कृपया भुक्तानी अगाडि बढाउनुहोस्।';
                    $link = self::PAY_LINK;
                } else {
                    $titleEn = 'Membership Approved';
                    $titleNe = 'सदस्यता स्वीकृत';
                    $bodyEn = 'Your membership request has been approved.';
                    $bodyNe = 'तपाईंको सदस्यता अनुरोध स्वीकृत भएको छ।';
                }
                break;

            case 'awaiting_payment':
                $titleEn = 'Invoice Issued — Payment Required';
                $titleNe = 'बीजक जारी — भुक्तानी आवश्यक';
                $bodyEn = 'An invoice has been issued for your membership. Tap to pay.';
                $bodyNe = 'तपाईंको सदस्यताका लागि बीजक जारी गरिएको छ। भुक्तानी गर्न ट्याप गर्नुहोस्।';
                $link = self::PAY_LINK;
                break;

            case 'needs_more_info':
                $titleEn = 'More Information Needed';
                $titleNe = 'थप जानकारी आवश्यक';
                if ($needsMoreInfoReason !== null) {
                    $bodyEn = "More information is needed for your membership request: {$needsMoreInfoReason}";
                    $bodyNe = "तपाईंको सदस्यता अनुरोधका लागि थप जानकारी आवश्यक छ: {$needsMoreInfoReason}";
                } else {
                    $bodyEn = 'More information is needed for your membership request. Please review and resubmit.';
                    $bodyNe = 'तपाईंको सदस्यता अनुरोधका लागि थप जानकारी आवश्यक छ। कृपया पुनः समीक्षा गरी पेश गर्नुहोस्।';
                }
                break;

            case 'rejected':
                $titleEn = 'Membership Request Not Approved';
                $titleNe = 'सदस्यता अनुरोध स्वीकृत भएन';
                if ($reviewNotes !== null) {
                    $bodyEn = "Your membership request was not approved: {$reviewNotes}";
                    $bodyNe = "तपाईंको सदस्यता अनुरोध स्वीकृत भएन: {$reviewNotes}";
                } else {
                    $bodyEn = 'Your membership request was not approved. Please contact admin for details.';
                    $bodyNe = 'तपाईंको सदस्यता अनुरोध स्वीकृत भएन। विवरणको लागि प्रशासकलाई सम्पर्क गर्नुहोस्।';
                }
                break;
        }

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'membership_status',
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => $link,
            'channel_mask' => $channelMask,
            // Stable machine keys so the mobile app can branch on status and
            // carry the reviewer's actual message without parsing the localized
            // body text.
            'data' => [
                'event' => 'membership_request_status',
                'status' => $status,
                'old_status' => $event->oldStatus,
                'request_id' => $request->id,
                'review_notes' => $reviewNotes,
                'needs_more_info_reason' => $needsMoreInfoReason,
            ],
        ]);
    }

    private function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
