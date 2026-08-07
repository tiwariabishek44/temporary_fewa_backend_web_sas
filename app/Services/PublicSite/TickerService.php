<?php

namespace App\Services\PublicSite;

use App\Models\News;
use App\Models\Notice;
use Illuminate\Support\Collection;

class TickerService
{
    /**
     * Return a merged, sorted-descending collection of published News and Notices
     * for use in the marquee ticker.
     *
     * Each item is a uniform array with:
     *   - type: 'news' | 'notice'
     *   - id: int
     *   - title: string (localized to the current app locale)
     *   - url: string (detail-page route)
     *   - published_at: string (ISO-8601)
     *
     * Up to $limit rows are fetched per model type, then the merged collection is
     * sorted newest-first and capped to $limit total items.
     *
     * @param  int  $limit  Max items per model type AND max items in the final
     *                      merged result (default 10).
     */
    public function items(int $limit = 10): Collection
    {
        $locale = app()->getLocale();

        $newsItems = News::query()
            ->published()
            ->latest('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (News $news) => [
                'type' => 'news',
                'id' => $news->id,
                'title' => $news->localizedTitle($locale),
                'url' => route('public.news.show', ['news' => $news->slug]),
                'published_at' => $news->published_at->toIso8601String(),
            ]);

        $noticeItems = Notice::query()
            ->published()
            ->latest('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (Notice $notice) => [
                'type' => 'notice',
                'id' => $notice->id,
                'title' => $notice->localizedTitle($locale),
                'url' => route('public.notices.show', ['notice' => $notice->id]),
                'published_at' => $notice->published_at->toIso8601String(),
            ]);

        return $newsItems
            ->concat($noticeItems)
            ->sortByDesc('published_at')
            ->take($limit)
            ->values();
    }
}
