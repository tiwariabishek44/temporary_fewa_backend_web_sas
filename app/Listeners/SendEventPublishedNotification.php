<?php

namespace App\Listeners;

use App\Events\EventPublished;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendEventPublishedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(EventPublished $event): void
    {
        $eventModel = $event->event;

        // Prefer the editorial summary; fall back to a trimmed body excerpt.
        // Event carries both `summary` and `body` translatable bases (same as
        // News), so this mirrors SendNewsPublishedNotification exactly.
        $summaryEn = $eventModel->summary_en
            ?: ($eventModel->body_en ? Str::limit(strip_tags((string) $eventModel->body_en), 160) : null);
        $summaryNe = $eventModel->summary_ne
            ?: ($eventModel->body_ne ? Str::limit(strip_tags((string) $eventModel->body_ne), 160) : null);

        // Broadcast: AudienceResolver gates broadcasts to active members
        // (is_member = true), so event pushes reach members only — consistent
        // with the news/press-release/notice flow. In-app + push only.
        $this->dispatcher->dispatch([
            'type' => 'event_published',
            'title_en' => $eventModel->title_en ? 'Event: '.$eventModel->title_en : 'New Event',
            'title_ne' => $eventModel->title_ne ? 'कार्यक्रम: '.$eventModel->title_ne : 'नयाँ कार्यक्रम',
            'body_en' => $summaryEn ?? 'A new event has been published.',
            'body_ne' => $summaryNe ?? 'एउटा नयाँ कार्यक्रम प्रकाशित गरिएको छ।',
            'link' => "/events/{$eventModel->id}",
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            'broadcast' => true,
            'environment' => app()->environment(),
        ]);
    }
}
