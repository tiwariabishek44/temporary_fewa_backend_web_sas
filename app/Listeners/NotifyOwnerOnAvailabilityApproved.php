<?php

namespace App\Listeners;

use App\Events\Availability\AvailabilityApproved;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyOwnerOnAvailabilityApproved implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(AvailabilityApproved $event): void
    {
        $sub = $event->submission;

        if (! $sub->user_id) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $sub->user_id,
            'type' => 'availability_approved',
            'title_en' => 'Availability Approved',
            'title_ne' => 'उपलब्धता स्वीकृत',
            'body_en' => 'Your availability submission has been approved.',
            'body_ne' => 'तपाईंको उपलब्धता पेश स्वीकृत भएको छ।',
            'link' => '/you/availability',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
