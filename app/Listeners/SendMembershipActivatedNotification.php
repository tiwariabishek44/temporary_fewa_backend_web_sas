<?php

namespace App\Listeners;

use App\Events\MembershipActivated;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendMembershipActivatedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MembershipActivated $event): void
    {
        $membership = $event->membership;
        $userId = $membership->member?->user_id;

        if (! $userId) {
            return;
        }

        $titleEn = $event->wasReactivated
            ? 'Membership Activated'
            : 'Welcome — Your Membership Is Active';
        $titleNe = $event->wasReactivated
            ? 'सदस्यता सक्रिय भयो'
            : 'स्वागत छ — तपाईंको सदस्यता सक्रिय भएको छ';

        $bodyEn = $event->wasReactivated
            ? 'Your membership has been activated. Welcome back!'
            : 'Your membership is now active. Welcome to the community!';
        $bodyNe = $event->wasReactivated
            ? 'तपाईंको सदस्यता सक्रिय भएको छ। पुनः स्वागत छ!'
            : 'तपाईंको सदस्यता अहिले सक्रिय भएको छ। समुदायमा स्वागत छ!';

        $channelMask = NotificationDispatcher::CHANNEL_IN_APP
            | NotificationDispatcher::CHANNEL_PUSH
            | NotificationDispatcher::CHANNEL_EMAIL;

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'membership_activated',
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => '/membership',
            'channel_mask' => $channelMask,
            'data' => [
                'membership_id' => $membership->id,
                'was_reactivated' => $event->wasReactivated,
            ],
        ]);
    }
}
