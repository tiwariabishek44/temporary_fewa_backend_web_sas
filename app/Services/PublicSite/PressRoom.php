<?php

namespace App\Services\PublicSite;

use App\Models\File;
use App\Models\PressRelease;
use App\Models\PressReleaseCategory;
use App\Support\Cache\TenantCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class PressRoom
{
    public function listPressReleases(
        string $locale,
        int $pageSize = 20,
        ?string $cursor = null,
        ?string $categorySlug = null,
        bool $includeAllLocales = false
    ): array {
        $cacheKey = $this->cacheKey('pr_index', [
            'locale' => $locale,
            'page_size' => $pageSize,
            'cursor' => $cursor,
            'category' => $categorySlug,
            'include_all' => $includeAllLocales,
            'version' => optional(PressRelease::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $pageSize,
            $cursor,
            $categorySlug,
            $includeAllLocales
        ): array {
            $query = PressRelease::query()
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
                ->map(fn (PressRelease $pr) => $this->mapPressReleaseSummary($pr, $locale, $includeAllLocales))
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
        $cacheKey = $this->cacheKey('pr_categories', [
            'locale' => $locale,
            'version' => optional(PressReleaseCategory::query()->latest('updated_at')->first())->updated_at?->timestamp,
            'pr_version' => optional(PressRelease::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($locale): array {
            return PressReleaseCategory::query()
                ->active()
                ->ordered()
                ->withCount(['pressReleases as published_press_release_count' => function ($query): void {
                    $query->published();
                }])
                ->get()
                ->map(fn (PressReleaseCategory $category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                    'order_index' => $category->order_index,
                    'is_active' => $category->is_active,
                    'press_release_count' => (int) $category->published_press_release_count,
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
        $cacheKey = $this->cacheKey('pr_latest', [
            'locale' => $locale,
            'limit' => $limit,
            'category' => $categorySlug,
            'include_all' => $includeAllLocales,
            'version' => optional(PressRelease::query()->latest('updated_at')->first())->updated_at?->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $limit,
            $includeAllLocales,
            $categorySlug
        ): array {
            $query = PressRelease::query()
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
                ->map(fn (PressRelease $pr) => $this->mapPressReleaseSummary($pr, $locale, $includeAllLocales))
                ->values()
                ->all();
        });
    }

    public function detail(PressRelease $pressRelease, string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = $this->cacheKey('pr_detail', [
            'id' => $pressRelease->id,
            'locale' => $locale,
            'include_all' => $includeAllLocales,
            'updated_at' => optional($pressRelease->updated_at)->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($pressRelease, $locale, $includeAllLocales): array {
            $pressRelease->loadMissing([
                'heroMedia',
                'officialDocument',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);

            $data = [
                'id' => $pressRelease->id,
                'slug' => $pressRelease->slug,
                'title' => $pressRelease->localizedTitle($locale),
                'summary' => $pressRelease->localizedSummary($locale),
                'body' => $pressRelease->localizedBody($locale),
                'hero_url' => $this->resolveFileUrl($pressRelease->heroMedia),
                'source_organization' => $pressRelease->localizedSourceOrganization($locale),
                'contact' => $this->buildContact($pressRelease),
                'official_document_url' => $this->resolveFileUrl($pressRelease->officialDocument),
                'published_at' => optional($pressRelease->published_at)?->toIso8601String(),
                'categories' => $pressRelease->categories
                    ->map(fn ($category) => [
                        'slug' => $category->slug,
                        'name' => $category->localizedName($locale),
                    ])->values()->all(),
                'attachments' => $pressRelease->attachments
                    ->map(fn ($attachment) => [
                        'id' => $attachment->id,
                        'url' => $this->resolveFileUrl($attachment->file),
                        'caption' => $attachment->localizedCaption($locale),
                    ])->values()->all(),
            ];

            if ($includeAllLocales) {
                $data['title_all_locales'] = [
                    'en' => $pressRelease->title_en,
                    'ne' => $pressRelease->title_ne,
                ];
                $data['summary_all_locales'] = [
                    'en' => $pressRelease->summary_en,
                    'ne' => $pressRelease->summary_ne,
                ];
                $data['body_all_locales'] = [
                    'en' => $pressRelease->body_en,
                    'ne' => $pressRelease->body_ne,
                ];
                $data['source_organization_all_locales'] = [
                    'en' => $pressRelease->source_organization_en,
                    'ne' => $pressRelease->source_organization_ne,
                ];
            }

            return $data;
        });
    }

    public function dashboardItems(string $locale, int $limit = 3): array
    {
        $payload = $this->listPressReleases($locale, $limit, null, null, false);

        return array_slice($payload['items'], 0, $limit);
    }

    private function mapPressReleaseSummary(PressRelease $pr, string $locale, bool $includeAllLocales): array
    {
        $summary = [
            'id' => $pr->id,
            'slug' => $pr->slug,
            'title' => $pr->localizedTitle($locale),
            'summary' => $this->trimSummary($pr->localizedSummary($locale) ?? strip_tags($pr->localizedBody($locale) ?? '')),
            'hero_url' => $this->resolveFileUrl($pr->heroMedia),
            'source_organization' => $pr->localizedSourceOrganization($locale),
            'published_at' => optional($pr->published_at)?->toIso8601String(),
            'categories' => $pr->categories
                ->map(fn ($category) => [
                    'slug' => $category->slug,
                    'name' => $category->localizedName($locale),
                ])->values()->all(),
        ];

        if ($includeAllLocales) {
            $summary['title_all_locales'] = [
                'en' => $pr->title_en,
                'ne' => $pr->title_ne,
            ];
            $summary['summary_all_locales'] = [
                'en' => $pr->summary_en,
                'ne' => $pr->summary_ne,
            ];
        }

        return $summary;
    }

    private function buildContact(PressRelease $pr): ?array
    {
        if (! $pr->contact_name && ! $pr->contact_email && ! $pr->contact_phone) {
            return null;
        }

        return [
            'name' => $pr->contact_name,
            'email' => $pr->contact_email,
            'phone' => $pr->contact_phone,
        ];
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
        // Sub-Orgs SP1 Phase B (Task 15): stamp the active suborg so a
        // suborg viewer never hits a cache entry that was populated for the
        // master (or a sibling suborg) context -- mirrors EventBoard's
        // Task 14 fix (itself mirroring Newsroom's Phase A Task 8 fix).
        // Null (no active suborg) produces an identical cache VALUE under a
        // new key (one-time cold cache on deploy); no key collision is
        // possible.
        $parts['sub_org'] = current_sub_org()?->id;

        $payload = Arr::map($parts, fn ($value) => is_bool($value) ? ($value ? '1' : '0') : ($value ?? 'null'));

        return sprintf('pressroom:%s:%s', $prefix, md5(json_encode($payload)));
    }
}
