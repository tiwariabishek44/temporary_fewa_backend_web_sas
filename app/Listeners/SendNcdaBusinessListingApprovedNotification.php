<?php

namespace App\Listeners;

use App\Events\NcdaBusinessListingApproved;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendNcdaBusinessListingApprovedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(NcdaBusinessListingApproved $event): void
    {
        $listing = $event->listing;
        $userId = $listing->user_id;

        if (! $userId) {
            return;
        }

        $name = $listing->business_name;

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'business_listing_approved',
            'title_en' => 'Business Listing Approved',
            'title_ne' => 'व्यवसाय सूची स्वीकृत',
            'body_en' => "Your listing \"{$name}\" has been approved and is now live in the directory.",
            'body_ne' => "तपाईंको सूची \"{$name}\" स्वीकृत भएको छ र अब निर्देशिकामा देखिन्छ।",
            'link' => '/you/my-directory-listing',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
