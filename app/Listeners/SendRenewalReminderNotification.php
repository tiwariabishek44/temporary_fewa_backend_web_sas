<?php

namespace App\Listeners;

use App\Events\RenewalReminder;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendRenewalReminderNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(RenewalReminder $event): void
    {
        $membership = $event->membership;
        $userId = $membership->member?->user_id;

        if (! $userId) {
            return;
        }

        $daysText = $event->daysUntilExpiry === 0
            ? 'today'
            : "in {$event->daysUntilExpiry} days";

        $daysTextNe = $event->daysUntilExpiry === 0
            ? 'आज'
            : "{$event->daysUntilExpiry} दिनमा";

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'renewal_reminder',
            'title_en' => 'Membership Renewal Reminder',
            'title_ne' => 'सदस्यता नवीकरण अनुस्मारक',
            'body_en' => "Your membership expires {$daysText}. Please renew to continue your membership.",
            'body_ne' => "तपाईंको सदस्यता {$daysTextNe} समाप्त हुनेछ। कृपया आफ्नो सदस्यता जारी राख्न नवीकरण गर्नुहोस्।",
            'link' => '/membership/renew',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH
                | NotificationDispatcher::CHANNEL_SMS
                | NotificationDispatcher::CHANNEL_EMAIL,
        ]);
    }
}
