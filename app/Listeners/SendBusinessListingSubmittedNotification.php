<?php

namespace App\Listeners;

use App\Events\BusinessListingSubmitted;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendBusinessListingSubmittedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(BusinessListingSubmitted $event): void
    {
        $listing = $event->listing;
        $userId = $listing->user_id;

        if (! $userId) {
            return;
        }

        $name = $listing->business_name;

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'business_listing_submitted',
            'title_en' => 'Business Listing Submitted',
            'title_ne' => 'व्यवसाय सूची पेश गरियो',
            'body_en' => "Your listing \"{$name}\" has been submitted and is pending review.",
            'body_ne' => "तपाईंको सूची \"{$name}\" पेश गरिएको छ र समीक्षाको प्रतीक्षामा छ।",
            'link' => '/you/my-business-listing',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
