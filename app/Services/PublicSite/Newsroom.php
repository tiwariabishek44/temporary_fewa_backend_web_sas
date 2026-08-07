<?php

namespace App\Services\PublicSite;

use App\Models\File;
use App\Models\News;
use App\Models\NewsCategory;
use App\Support\Cache\TenantCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class Newsroom
{
    public function listNews(
        string $locale,
        int $pageSize = 20,
        ?string $cursor = null,
        ?string $categorySlug = null,
        bool $includeAllLocales = false
    ): array {
        $cacheKey = $this->cacheKey('news_index', [
            'locale' => $locale,
            'page_size' => $pageSize,
            'cursor' => $cursor,
            'category' => $categorySlug,
            'include_all' => $includeAllLocales,
            'version' => optional(News::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $pageSize,
            $cursor,
            $categorySlug,
            $includeAllLocales
        ): array {
            $query = News::query()
                ->published()
                ->with([
                    'heroMedia',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->featuredFirst();

            if ($categorySlug) {
                $query->whereHas('categories', fn ($q) => $q->where('slug', $categorySlug));
            }

            /** @var CursorPaginator $paginator */
            $paginator = $query->cursorPaginate(
                perPage: $pageSize,
                cursor: $cursor,
                cursorName: 'cursor'
            );

            $items = $paginator->getCollection()
                ->map(fn (News $news) => $this->mapNewsSummary($news, $locale, $includeAllLocales))
                ->values()
                ->all();

            return [
                'items' => $items,
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'page_size' => $paginator->perPage(),
            ];
        });
    }

    public function listCategories(string $locale): array
    {
        $cacheKey = $this->cacheKey('news_categories', [
            'locale' => $locale,
            'version' => optional(NewsCategory::query()->latest('updated_at')->first())->updated_at?->timestamp,
            'news_version' => optional(News::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($locale): array {
            return NewsCategory::query()
                ->active()
                ->ordered()
                ->withCount(['news as published_news_count' => function ($query): void {
                    $query->published();
                }])
                ->get()
                ->map(fn (NewsCategory $category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                    'order_index' => $category->order_index,
                    'is_active' => $category->is_active,
                    'news_count' => (int) $category->published_news_count,
                ])
                ->values()
                ->all();
        });
    }

    public function listLatest(
        string $locale,
        int $limit = 4,
        bool $includeAllLocales = false,
        ?string $categorySlug = null
    ): array {
        $cacheKey = $this->cacheKey('news_latest', [
            'locale' => $locale,
            'limit' => $limit,
            'category' => $categorySlug,
            'include_all' => $includeAllLocales,
            'version' => optional(News::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $limit,
            $includeAllLocales,
            $categorySlug
        ): array {
            $query = News::query()
                ->published()
                ->with([
                    'heroMedia',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->featuredFirst();

            if ($categorySlug) {
                $query->whereHas('categories', fn ($q) => $q->where('slug', $categorySlug));
            }

            return $query
                ->limit($limit)
                ->get()
                ->map(fn (News $news) => $this->mapNewsSummary($news, $locale, $includeAllLocales))
                ->values()
                ->all();
        });
    }

    public function detail(News $news, string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = $this->cacheKey('news_detail', [
            'id' => $news->id,
            'locale' => $locale,
            'include_all' => $includeAllLocales,
            'updated_at' => optional($news->updated_at)->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($news, $locale, $includeAllLocales): array {
            $news->loadMissing([
                'heroMedia',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);

            $data = [
                'id' => $news->id,
                'slug' => $news->slug,
                'title' => $news->localizedTitle($locale),
                'summary' => $news->localizedSummary($locale),
                'body' => $news->localizedBody($locale),
                'hero_url' => $this->resolveFileUrl($news->heroMedia),
                'published_at' => optional($news->published_at)?->toIso8601String(),
                // Sub-Orgs SP1 Phase A (Task 9): lets the mobile client render a
                // master-broadcast badge on a suborg viewer's feed. Additive.
                'is_master' => $news->sub_org_id === null,
                'categories' => $news->categories
                    ->map(fn ($category) => [
                        'slug' => $category->slug,
                        'name' => $category->localizedName($locale),
                    ])->values()->all(),
                'attachments' => $news->attachments
                    ->map(fn ($attachment) => [
                        'id' => $attachment->id,
                        'url' => $this->resolveFileUrl($attachment->file),
                        'caption' => $attachment->localizedCaption($locale),
                    ])->values()->all(),
            ];

            if ($includeAllLocales) {
                $data['title_all_locales'] = [
                    'en' => $news->title_en,
                    'ne' => $news->title_ne,
                ];
                $data['summary_all_locales'] = [
                    'en' => $news->summary_en,
                    'ne' => $news->summary_ne,
                ];
                $data['body_all_locales'] = [
                    'en' => $news->body_en,
                    'ne' => $news->body_ne,
                ];
            }

            return $data;
        });
    }

    public function dashboardItems(string $locale, int $limit = 3): array
    {
        $payload = $this->listNews($locale, $limit, null, null, false);

        return array_slice($payload['items'], 0, $limit);
    }

    private function mapNewsSummary(News $news, string $locale, bool $includeAllLocales): array
    {
        $summary = [
            'id' => $news->id,
            'slug' => $news->slug,
            'title' => $news->localizedTitle($locale),
            'summary' => $this->trimSummary($news->localizedSummary($locale) ?? strip_tags($news->localizedBody($locale) ?? '')),
            'hero_url' => $this->resolveFileUrl($news->heroMedia),
            'published_at' => optional($news->published_at)?->toIso8601String(),
            // Sub-Orgs SP1 Phase A (Task 9): lets the mobile client render a
            // master-broadcast badge on a suborg viewer's feed. Additive.
            'is_master' => $news->sub_org_id === null,
            'categories' => $news->categories
                ->map(fn ($category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                ])->values()->all(),
        ];

        if ($includeAllLocales) {
            $summary['title_all_locales'] = [
                'en' => $news->title_en,
                'ne' => $news->title_ne,
            ];
            $summary['summary_all_locales'] = [
                'en' => $news->summary_en,
                'ne' => $news->summary_ne,
            ];
        }

        return $summary;
    }

    private function resolveFileUrl(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        return \Storage::disk($file->disk)->url($file->path);
    }

    private function trimSummary(?string $content): ?string
    {
        if (! $content) {
            return null;
        }

        $sanitized = trim(strip_tags($content));

        return Str::limit($sanitized, 200);
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function cacheKey(string $prefix, array $parts): string
    {
        // Sub-Orgs SP1 Phase A (Task 8): stamp the active suborg so a
        // suborg viewer never hits a cache entry that was populated for the
        // master (or a sibling suborg) context -- see SubOrgScope's
        // docblock for why the underlying query differs per viewer even
        // though this cacheKey() call site itself doesn't know about
        // suborgs. Null (no active suborg) keeps existing master/no-context
        // cache entries byte-for-byte identical to before this task.
        $parts['sub_org'] = current_sub_org()?->id;

        $payload = Arr::map($parts, fn ($value) => is_bool($value) ? ($value ? '1' : '0') : ($value ?? 'null'));

        return sprintf('newsroom:%s:%s', $prefix, md5(json_encode($payload)));
    }
}
