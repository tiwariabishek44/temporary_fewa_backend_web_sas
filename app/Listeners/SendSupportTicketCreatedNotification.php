<?php

namespace App\Listeners;

use App\Events\SupportTicketCreated;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendSupportTicketCreatedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(SupportTicketCreated $event): void
    {
        $ticket = $event->ticket;
        $userId = $ticket->user_id;

        if (! $userId) {
            return;
        }

        $subject = $ticket->subject ?: $ticket->reference;

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'support_ticket_created',
            'title_en' => 'Your support ticket has been raised',
            'title_ne' => 'तपाईंको सहयोग टिकट दर्ता भएको छ',
            'body_en' => "We have received your ticket: {$subject}. Our team will respond shortly.",
            'body_ne' => "हामीले तपाईंको टिकट प्राप्त गरेका छौं: {$subject}। हाम्रो टोलीले छिट्टै जवाफ दिनेछ।",
            'link' => "/support/tickets/{$ticket->id}",
            'data' => [
                'ticket_id' => (string) $ticket->id,
                'ticket_reference' => (string) $ticket->reference,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
