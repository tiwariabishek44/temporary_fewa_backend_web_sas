<?php

namespace App\Listeners;

use App\Events\PaymentReceived;
use App\Models\Payment;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendPaymentReceivedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(PaymentReceived $event): void
    {
        $payment = $event->payment->fresh(['invoice.membershipRequest', 'invoice.member.user']);
        $userId = $payment->invoice?->membershipRequest?->user_id
            ?? $payment->invoice?->member?->user?->id;

        if (! $userId) {
            return;
        }

        [$titleEn, $bodyEn, $titleNe, $bodyNe, $channelMask] = match ($payment->status) {
            Payment::STATUS_SUCCEEDED => [
                'Payment approved',
                'Your payment has been approved. Membership activation will continue automatically.',
                'भुक्तानी स्वीकृत',
                'तपाईंको भुक्तानी स्वीकृत भएको छ। सदस्यता सक्रिय गर्ने प्रक्रिया स्वचालित रूपमा अगाडि बढ्छ।',
                NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH | NotificationDispatcher::CHANNEL_EMAIL | NotificationDispatcher::CHANNEL_SMS,
            ],
            Payment::STATUS_FAILED => [
                'Payment rejected',
                'Your payment slip was rejected. Please upload a new slip so we can continue.',
                'भुक्तानी अस्वीकृत',
                'तपाईंको भुक्तानी स्लिप अस्वीकृत भयो। कृपया नयाँ स्लिप अपलोड गर्नुहोस्।',
                NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH | NotificationDispatcher::CHANNEL_EMAIL,
            ],
            default => [
                'Payment received',
                'We received your payment and it is now queued for review.',
                'भुक्तानी प्राप्त',
                'हामीले तपाईँको भुक्तानी प्राप्त गरेका छौं र अहिले समीक्षा हुँदैछ।',
                NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH | NotificationDispatcher::CHANNEL_EMAIL,
            ],
        };

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'payment_status',
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => route('dashboard.payments.show', $payment->invoice_id),
            'channel_mask' => $channelMask,
        ]);
    }
}
