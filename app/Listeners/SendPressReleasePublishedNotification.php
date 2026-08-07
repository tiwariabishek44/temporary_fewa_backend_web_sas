<?php

namespace App\Listeners;

use App\Events\PressReleasePublished;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendPressReleasePublishedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(PressReleasePublished $event): void
    {
        $pressRelease = $event->pressRelease;

        // Prefer the editorial summary; fall back to a trimmed body excerpt.
        $summaryEn = $pressRelease->summary_en
            ?: ($pressRelease->body_en ? Str::limit(strip_tags((string) $pressRelease->body_en), 160) : null);
        $summaryNe = $pressRelease->summary_ne
            ?: ($pressRelease->body_ne ? Str::limit(strip_tags((string) $pressRelease->body_ne), 160) : null);

        // Broadcast: AudienceResolver gates broadcasts to active members
        // (is_member = true), so press-release pushes reach members only —
        // consistent with the notice flow. In-app + push only.
        $this->dispatcher->dispatch([
            'type' => 'press_release_published',
            'title_en' => $pressRelease->title_en ? 'Press Release: '.$pressRelease->title_en : 'New Press Release',
            'title_ne' => $pressRelease->title_ne ? 'प्रेस विज्ञप्ति: '.$pressRelease->title_ne : 'नयाँ प्रेस विज्ञप्ति',
            'body_en' => $summaryEn ?? 'A new press release has been published.',
            'body_ne' => $summaryNe ?? 'एउटा नयाँ प्रेस विज्ञप्ति प्रकाशित गरिएको छ।',
            'link' => "/press-releases/{$pressRelease->id}",
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            'broadcast' => true,
            'environment' => app()->environment(),
        ]);
    }
}
