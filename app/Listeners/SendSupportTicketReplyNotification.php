<?php

namespace App\Listeners;

use App\Events\SupportTicketReplied;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendSupportTicketReplyNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(SupportTicketReplied $event): void
    {
        $ticket = $event->ticket;
        $userId = $ticket->user_id;

        if (! $userId) {
            return;
        }

        $subject = $ticket->subject ?: $ticket->reference;
        $preview = Str::limit(trim(strip_tags($event->message->body)), 120);

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'support_ticket_reply',
            'title_en' => 'New reply to your support ticket',
            'title_ne' => 'तपाईंको सहयोग टिकटमा नयाँ जवाफ',
            'body_en' => $preview !== ''
                ? $preview
                : "Support has replied to your ticket: {$subject}",
            'body_ne' => $preview !== ''
                ? $preview
                : "सहयोग टोलीले तपाईंको टिकटमा जवाफ दिएको छ: {$subject}",
            'link' => "/support/tickets/{$ticket->id}",
            'data' => [
                'ticket_id' => (string) $ticket->id,
                'ticket_reference' => (string) $ticket->reference,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
