<?php

namespace App\Listeners;

use App\Events\NoticePublished;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendNoticePublishedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(NoticePublished $event): void
    {
        $notice = $event->notice;

        $summaryEn = $notice->body_en
            ? Str::limit(strip_tags((string) $notice->body_en), 160)
            : null;
        $summaryNe = $notice->body_ne
            ? Str::limit(strip_tags((string) $notice->body_ne), 160)
            : null;

        $audienceSnapshot = $notice->audience_snapshot ?? [];
        $broadcast = (bool) ($audienceSnapshot['broadcast'] ?? true);
        $audienceFilters = array_filter(
            $audienceSnapshot,
            static fn ($value, $key) => $key !== 'broadcast',
            ARRAY_FILTER_USE_BOTH
        );

        $this->dispatcher->dispatch([
            'type' => 'notice_published',
            'title_en' => $notice->title_en ? 'New Notice: '.$notice->title_en : 'New Notice',
            'title_ne' => $notice->title_ne ? 'नयाँ सूचना: '.$notice->title_ne : 'नयाँ सूचना',
            'body_en' => $summaryEn ?? 'A new notice has been published.',
            'body_ne' => $summaryNe ?? 'एउटा नयाँ सूचना प्रकाशित गरिएको छ।',
            'link' => "/notices/{$notice->id}",
            'channel_mask' => (int) $notice->channel_mask,
            'broadcast' => $broadcast,
            'audience_filters' => $audienceFilters,
            'send_email' => (bool) $notice->send_email,
            'notice_id' => $notice->id,
            'attach_notice' => $notice,
            'environment' => $notice->delivery_environment ?? app()->environment(),
        ]);
    }
}
