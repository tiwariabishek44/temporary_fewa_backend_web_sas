<?php

namespace App\Listeners;

use App\Events\NewsPublished;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendNewsPublishedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(NewsPublished $event): void
    {
        $news = $event->news;

        // Prefer the editorial summary; fall back to a trimmed body excerpt.
        $summaryEn = $news->summary_en
            ?: ($news->body_en ? Str::limit(strip_tags((string) $news->body_en), 160) : null);
        $summaryNe = $news->summary_ne
            ?: ($news->body_ne ? Str::limit(strip_tags((string) $news->body_ne), 160) : null);

        // Broadcast: AudienceResolver gates broadcasts to active members
        // (is_member = true), so news pushes reach members only — consistent
        // with the notice flow. In-app + push only (no email/SMS for news).
        $this->dispatcher->dispatch([
            'type' => 'news_published',
            'title_en' => $news->title_en ? 'News: '.$news->title_en : 'New News Article',
            'title_ne' => $news->title_ne ? 'समाचार: '.$news->title_ne : 'नयाँ समाचार',
            'body_en' => $summaryEn ?? 'A new news article has been published.',
            'body_ne' => $summaryNe ?? 'एउटा नयाँ समाचार प्रकाशित गरिएको छ।',
            'link' => "/news/{$news->id}",
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            'broadcast' => true,
            'environment' => app()->environment(),
        ]);
    }
}
