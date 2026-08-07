<?php

namespace App\Listeners;

use App\Events\NcdaBusinessListingRejected;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendNcdaBusinessListingRejectedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(NcdaBusinessListingRejected $event): void
    {
        $listing = $event->listing;
        $userId = $listing->user_id;

        if (! $userId) {
            return;
        }

        $name = $listing->business_name;
        $reason = trim($event->reason);

        $bodyEn = "Your listing \"{$name}\" was rejected.";
        $bodyNe = "तपाईंको सूची \"{$name}\" अस्वीकृत गरियो।";

        if ($reason !== '') {
            $bodyEn .= " Reason: {$reason}";
            $bodyNe .= " कारण: {$reason}";
        }

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'business_listing_rejected',
            'title_en' => 'Business Listing Rejected',
            'title_ne' => 'व्यवसाय सूची अस्वीकृत',
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => '/you/my-directory-listing',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
