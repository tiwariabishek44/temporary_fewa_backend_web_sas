<?php

namespace App\Services\PublicSite;

use App\Models\Event;
use App\Models\EventCategory;
use App\Models\File;
use App\Support\Cache\TenantCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class EventBoard
{
    public function listEvents(
        string $locale,
        int $pageSize = 20,
        ?string $cursor = null,
        ?string $categorySlug = null,
        ?string $timeframe = null,
        bool $includeAllLocales = false
    ): array {
        $cacheKey = $this->cacheKey('events_index', [
            'locale' => $locale,
            'page_size' => $pageSize,
            'cursor' => $cursor,
            'category' => $categorySlug,
            'timeframe' => $timeframe,
            'include_all' => $includeAllLocales,
            'version' => optional(Event::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $pageSize,
            $cursor,
            $categorySlug,
            $timeframe,
            $includeAllLocales
        ): array {
            $query = Event::query()
                ->published()
                ->where('is_members_only', false)
                ->with([
                    'heroMedia',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->featuredFirst();

            if ($categorySlug) {
                $query->whereHas('categories', fn ($q) => $q->where('slug', $categorySlug));
            }

            if ($timeframe === 'upcoming') {
                $query->upcoming();
            } elseif ($timeframe === 'past') {
                $query->past();
            }

            /** @var CursorPaginator $paginator */
            $paginator = $query->cursorPaginate(
                perPage: $pageSize,
                cursor: $cursor,
                cursorName: 'cursor'
            );

            $items = $paginator->getCollection()
                ->map(fn (Event $event) => $this->mapEventSummary($event, $locale, $includeAllLocales))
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
        $cacheKey = $this->cacheKey('event_categories', [
            'locale' => $locale,
            'version' => optional(EventCategory::query()->latest('updated_at')->first())->updated_at?->timestamp,
            'events_version' => optional(Event::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($locale): array {
            return EventCategory::query()
                ->active()
                ->ordered()
                ->withCount(['events as published_event_count' => function ($query): void {
                    $query->published();
                }])
                ->get()
                ->map(fn (EventCategory $category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                    'order_index' => $category->order_index,
                    'is_active' => $category->is_active,
                    'event_count' => (int) $category->published_event_count,
                ])
                ->values()
                ->all();
        });
    }

    public function listUpcoming(
        string $locale,
        int $limit = 4,
        bool $includeAllLocales = false,
        ?string $categorySlug = null,
        bool $includeMembersOnly = false,
    ): array {
        $cacheKey = $this->cacheKey('events_upcoming', [
            'locale' => $locale,
            'limit' => $limit,
            'category' => $categorySlug,
            'include_all' => $includeAllLocales,
            'members' => $includeMembersOnly,
            'version' => optional(Event::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $limit,
            $includeAllLocales,
            $categorySlug,
            $includeMembersOnly,
        ): array {
            $query = Event::query()
                ->published()
                ->when(! $includeMembersOnly, fn ($q) => $q->where('is_members_only', false))
                ->upcoming()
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
                ->map(fn (Event $event) => $this->mapEventSummary($event, $locale, $includeAllLocales))
                ->values()
                ->all();
        });
    }

    public function detail(Event $event, string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = $this->cacheKey('event_detail', [
            'id' => $event->id,
            'locale' => $locale,
            'include_all' => $includeAllLocales,
            'updated_at' => optional($event->updated_at)->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($event, $locale, $includeAllLocales): array {
            $event->loadMissing([
                'heroMedia',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);

            $data = [
                'id' => $event->id,
                'slug' => $event->slug,
                'title' => $event->localizedTitle($locale),
                'summary' => $event->localizedSummary($locale),
                'body' => $event->localizedBody($locale),
                'venue' => $event->localizedVenue($locale),
                'venue_url' => $event->venue_url,
                'starts_at' => optional($event->starts_at)?->toIso8601String(),
                'ends_at' => optional($event->ends_at)?->toIso8601String(),
                'registration_opens_at' => optional($event->registration_opens_at)?->toIso8601String(),
                'registration_closes_at' => optional($event->registration_closes_at)?->toIso8601String(),
                'capacity' => $event->capacity,
                'registered_count' => $event->registeredCount(),
                'is_registration_open' => $event->isRegistrationOpen(),
                'is_members_only' => $event->is_members_only,
                'hero_url' => $this->resolveFileUrl($event->heroMedia),
                'published_at' => optional($event->published_at)?->toIso8601String(),
                'categories' => $event->categories
                    ->map(fn ($category) => [
                        'slug' => $category->slug,
                        'name' => $category->localizedName($locale),
                    ])->values()->all(),
                'attachments' => $event->attachments
                    ->map(fn ($attachment) => [
                        'id' => $attachment->id,
                        'url' => $this->resolveFileUrl($attachment->file),
                        'caption' => $attachment->localizedCaption($locale),
                    ])->values()->all(),
            ];

            if ($includeAllLocales) {
                $data['title_all_locales'] = [
                    'en' => $event->title_en,
                    'ne' => $event->title_ne,
                ];
                $data['summary_all_locales'] = [
                    'en' => $event->summary_en,
                    'ne' => $event->summary_ne,
                ];
                $data['body_all_locales'] = [
                    'en' => $event->body_en,
                    'ne' => $event->body_ne,
                ];
                $data['venue_all_locales'] = [
                    'en' => $event->venue_en,
                    'ne' => $event->venue_ne,
                ];
            }

            return $data;
        });
    }

    public function dashboardItems(string $locale, int $limit = 3): array
    {
        return $this->listUpcoming($locale, $limit);
    }

    private function mapEventSummary(Event $event, string $locale, bool $includeAllLocales): array
    {
        $summary = [
            'id' => $event->id,
            'slug' => $event->slug,
            'title' => $event->localizedTitle($locale),
            'summary' => $this->trimSummary($event->localizedSummary($locale) ?? strip_tags($event->localizedBody($locale) ?? '')),
            'venue' => $event->localizedVenue($locale),
            'starts_at' => optional($event->starts_at)?->toIso8601String(),
            'ends_at' => optional($event->ends_at)?->toIso8601String(),
            'is_members_only' => $event->is_members_only,
            'is_registration_open' => $event->isRegistrationOpen(),
            'hero_url' => $this->resolveFileUrl($event->heroMedia),
            'published_at' => optional($event->published_at)?->toIso8601String(),
            'categories' => $event->categories
                ->map(fn ($category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                ])->values()->all(),
        ];

        if ($includeAllLocales) {
            $summary['title_all_locales'] = [
                'en' => $event->title_en,
                'ne' => $event->title_ne,
            ];
            $summary['summary_all_locales'] = [
                'en' => $event->summary_en,
                'ne' => $event->summary_ne,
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
        // Sub-Orgs SP1 Phase B (Task 14): stamp the active suborg so a
        // suborg viewer never hits a cache entry that was populated for the
        // master (or a sibling suborg) context -- mirrors Newsroom's Phase A
        // Task 8 fix. Null (no active suborg) produces an identical cache
        // VALUE under a new key (one-time cold cache on deploy); no key
        // collision is possible.
        $parts['sub_org'] = current_sub_org()?->id;

        $payload = Arr::map($parts, fn ($value) => is_bool($value) ? ($value ? '1' : '0') : ($value ?? 'null'));

        return sprintf('eventboard:%s:%s', $prefix, md5(json_encode($payload)));
    }
}
