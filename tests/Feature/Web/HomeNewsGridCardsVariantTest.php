<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

class HomeNewsGridCardsVariantTest extends TestCase
{
    public function test_press_release_cards_use_press_release_feed_not_notice_feed(): void
    {
        $html = view('public.home.sections.news_grid.cards', [
            'home' => [
                'latest_news' => [
                    'items' => [],
                ],
            ],
            'locale' => 'en',
            'latestDownloads' => [],
            'latestPressReleases' => [
                [
                    'slug' => 'association-briefing',
                    'title' => 'Press Release Only',
                    'source_organization' => 'Media Desk',
                    'published_at' => now()->toIso8601String(),
                    'hero_url' => null,
                ],
            ],
            'latestNotices' => [
                [
                    'id' => 321,
                    'title' => 'Notice Only',
                    'published_at' => now()->toIso8601String(),
                    'web_url' => route('public.notices.show', 321),
                    'has_attachments' => false,
                ],
            ],
        ])->render();

        $this->assertStringContainsString('Press Release Only', $html);
        $this->assertStringContainsString('Media Desk', $html);
        $this->assertStringContainsString(route('public.press-releases.show', 'association-briefing'), $html);
        $this->assertStringContainsString(route('public.press-releases'), $html);
        $this->assertStringNotContainsString('Notice Only', $html);
    }
}
