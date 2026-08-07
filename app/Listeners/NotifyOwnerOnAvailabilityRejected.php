<?php

namespace App\Listeners;

use App\Events\Availability\AvailabilityRejected;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyOwnerOnAvailabilityRejected implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(AvailabilityRejected $event): void
    {
        $sub = $event->submission;
        $reason = trim($event->reason);

        if (! $sub->user_id) {
            return;
        }

        $bodyEn = 'Your availability submission was not approved.';
        $bodyNe = 'तपाईंको उपलब्धता पेश स्वीकृत भएन।';

        if ($reason !== '') {
            $bodyEn .= " Reason: {$reason}";
            $bodyNe .= " कारण: {$reason}";
        }

        $this->dispatcher->dispatch([
            'user_id' => $sub->user_id,
            'type' => 'availability_rejected',
            'title_en' => 'Availability Update Needed',
            'title_ne' => 'उपलब्धता अद्यावधिक आवश्यक',
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => '/you/availability',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
