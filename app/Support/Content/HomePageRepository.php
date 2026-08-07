<?php

namespace App\Support\Content;

use App\Models\Associate;
use App\Models\AssociateType;
use App\Models\HomePage;
use App\Models\News;
use App\Support\Media\MediaResolver;
use Illuminate\Support\Facades\Schema;

class HomePageRepository
{
    /**
     * Fetch data for public web rendering. Falls back to the latest record even if unpublished.
     *
     * @return array<string, mixed>
     */
    public static function forWeb(string $locale): array
    {
        $payload = self::resolve($locale, false);

        if ($payload) {
            return $payload;
        }

        return [
            'banner' => [
                'image_url' => MediaResolver::url(null),
                'mobile_image_url' => MediaResolver::url(null),
                'image_alt' => null,
            ],
            'who_we_are' => [
                'title' => $locale === 'ne' ? 'हाम्रो बारे' : 'Who We Are',
                'subtitle' => null,
                'description' => '',
                'image_url' => MediaResolver::url(null),
                'image_alt' => null,
                'stats' => [],
            ],
            'vision' => [
                'vision' => null,
                'mission' => null,
                'objectives' => null,
            ],
            'president' => [
                'title' => $locale === 'ne' ? 'अध्यक्षको सन्देश' : 'President Message',
                'subtitle' => null,
                'body' => '',
                'photo_url' => MediaResolver::url(null),
                'name' => '',
                'position' => '',
            ],
            'associates' => [
                'title' => $locale === 'ne' ? 'हाम्रो साझेदार' : 'Our Associates',
                'subtitle' => null,
                // Flat list kept for back-compat (API + legacy consumers).
                'items' => self::associatesForPlacement('home_section', $locale),
                // Per-type groups for the public home section blades (each type
                // renders as its own labelled block).
                'groups' => self::groupedAssociates($locale, 'home_section'),
            ],
            'mobile_app' => [
                'is_active' => false,
                'title' => $locale === 'ne' ? 'हाम्रो मोबाइल एप' : 'Download our mobile app',
                'body' => '',
                'cta_label' => $locale === 'ne' ? 'डाउनलोड गर्नुहोस्' : 'Download',
                'cta_url' => null,
                'ios_url' => null,
                'android_url' => null,
                'apk_url' => null,
                'image_url' => MediaResolver::url(null),
                'image_alt' => null,
                'image_2_url' => null,
                'image_2_alt' => null,
            ],
            'latest_news' => [
                'title' => $locale === 'ne' ? 'नवीनतम समाचार' : 'Latest News',
                'cta_label' => $locale === 'ne' ? 'सबै समाचार हेर्नुहोस्' : 'View more',
                'items' => [],
            ],
        ];
    }

    /**
     * Fetch data for public API consumption (published only).
     *
     * @return array<string, mixed>|null
     */
    public static function forApi(string $locale): ?array
    {
        return self::resolve($locale, true);
    }

    /**
     * Fetch only the president section for API consumption.
     *
     * @return array<string, mixed>|null
     */
    public static function presidentForApi(string $locale): ?array
    {
        $payload = self::resolve($locale, true);

        if (! $payload) {
            return null;
        }

        return $payload['president'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function resolve(string $locale, bool $onlyPublished): ?array
    {
        $query = HomePage::query()
            ->with([
                'stats' => fn ($builder) => $builder->active()->orderBy('order_index')->orderBy('id'),
            ])
            ->orderByDesc('id');

        if ($onlyPublished) {
            $query->published();
        }

        /** @var HomePage|null $page */
        $page = $query->first();

        if (! $page) {
            return null;
        }

        $newsLimit = max(1, min(6, $page->latest_news_limit ?? 3));
        $newsItems = News::query()
            ->with(['heroMedia'])
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->take($newsLimit)
            ->get();

        return [
            'banner' => [
                'image_url' => MediaResolver::url($page->banner_image_path),
                'mobile_image_url' => MediaResolver::url($page->banner_mobile_image_path),
                'image_alt' => $page->localized('banner_image_alt', $locale),
            ],
            'who_we_are' => [
                'title' => $page->localized('who_title', $locale),
                'subtitle' => $page->localized('who_subtitle', $locale),
                'description' => $page->localized('who_description', $locale),
                'image_url' => MediaResolver::url($page->who_image_path),
                'image_alt' => $page->localized('who_image_alt', $locale),
                'stats' => $page->stats->map(function ($stat) use ($locale) {
                    return [
                        'value' => $stat->stat_value,
                        'description' => $stat->localized('description', $locale),
                    ];
                })->values()->all(),
            ],
            'vision' => [
                'vision' => $page->localized('vision', $locale),
                'mission' => $page->localized('mission', $locale),
                'objectives' => $page->localized('objectives', $locale),
            ],
            'president' => [
                'title' => $page->localized('president_title', $locale),
                'subtitle' => $page->localized('president_subtitle', $locale),
                'body' => $page->localized('president_body', $locale),
                'photo_url' => MediaResolver::url($page->president_photo_path),
                'name' => $page->localized('president_name', $locale),
                'position' => $page->localized('president_position', $locale),
            ],
            'associates' => [
                'title' => $page->localized('associates_title', $locale),
                'subtitle' => $page->localized('associates_subtitle', $locale),
                // Flat list kept for back-compat (API + legacy consumers).
                'items' => self::associatesForPlacement('home_section', $locale),
                // Per-type groups for the public home section blades (each type
                // renders as its own labelled block).
                'groups' => self::groupedAssociates($locale, 'home_section'),
            ],
            'mobile_app' => [
                'is_active' => (bool) $page->mobile_app_is_active,
                'title' => $page->localized('mobile_app_title', $locale),
                'body' => $page->localized('mobile_app_body', $locale),
                'cta_label' => $page->localized('mobile_app_cta_label', $locale),
                'cta_url' => $page->mobile_app_cta_url,
                'ios_url' => $page->mobile_app_ios_url,
                'android_url' => $page->mobile_app_android_url,
                'apk_url' => $page->mobile_app_apk_url,
                'image_url' => MediaResolver::url($page->mobile_app_image_path),
                'image_alt' => $page->localized('mobile_app_image_alt', $locale),
                // Null-safe so the dual-phone variant can fall back to a single
                // phone when no second screenshot is set (MediaResolver would
                // otherwise return a placeholder URL and defeat the fallback).
                'image_2_url' => $page->mobile_app_image_2_path ? MediaResolver::url($page->mobile_app_image_2_path) : null,
                'image_2_alt' => $page->localized('mobile_app_image_2_alt', $locale),
            ],
            'latest_news' => [
                'title' => $page->localized('latest_news_title', $locale),
                'cta_label' => $page->localized('latest_news_cta', $locale),
                'items' => $newsItems->map(function (News $news) use ($locale) {
                    return [
                        'id' => $news->id,
                        'title' => $news->localizedTitle($locale),
                        'summary' => $news->localizedSummary($locale),
                        'slug' => $news->slug,
                        'published_at' => optional($news->published_at)->toIso8601String(),
                        'hero_url' => $news->hero_media_id ? MediaResolver::url(optional($news->heroMedia)->path ?? null) : null,
                        'web_url' => route('public.news.show', $news),
                    ];
                })->values()->all(),
            ],
        ];
    }

    /**
     * Flat list of active associates whose (active) type carries the given
     * placement, ordered by type then associate. Shape matches the legacy
     * home-section payload so the existing associates section variants render
     * unchanged.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function associatesForPlacement(string $placement, string $locale): array
    {
        // `associate_types`/`associates` live only in tenant DBs. On requests
        // with no resolved tenant (central/apex host, or an unidentified domain
        // such as the wildcard `m` host), the default connection points at the
        // central DB where these tables do not exist, so the query throws and
        // 500s. The public layout renders <x-public.associates-block> on every
        // page, so an unguarded query here is a fleet-wide central-500 storm.
        //
        // Lead with the tenant signal (mirrors MenuTree::publishedCustomPages():
        // empty outside tenant context) and — only when no tenant is booted —
        // confirm the table is actually unreachable before bailing. The `&&`
        // short-circuits on the hot tenant path (initialized === true), so tenant
        // requests pay zero extra cost, while central/unidentified requests
        // return empty without ever issuing the failing query.
        if (! tenancy()->initialized && ! Schema::hasTable('associate_types')) {
            return [];
        }

        $types = AssociateType::query()
            ->active()
            ->placement($placement)
            ->ordered()
            ->with(['associates' => fn ($builder) => $builder->active()->ordered()])
            ->get();

        $items = [];

        foreach ($types as $type) {
            foreach ($type->associates as $associate) {
                $items[] = self::associateItem($associate, $locale);
            }
        }

        return $items;
    }

    /**
     * Active types for a placement, each with its active associates, for grouped
     * rendering (the /associates page and per-type public blocks in Phase 2).
     * Pass placement = null to return every active type regardless of placement.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function groupedAssociates(string $locale, ?string $placement = null): array
    {
        // Same central/unidentified-tenant guard as associatesForPlacement(): the
        // home path (forWeb/resolve) also loads grouped associates, so keep it
        // from querying `associate_types` against the central DB. `&&` short-
        // circuits on the tenant path so booted-tenant requests pay no extra cost.
        if (! tenancy()->initialized && ! Schema::hasTable('associate_types')) {
            return [];
        }

        $query = AssociateType::query()
            ->active()
            ->ordered()
            ->with(['associates' => fn ($builder) => $builder->active()->ordered()]);

        if ($placement !== null) {
            $query->placement($placement);
        }

        return $query->get()->map(function (AssociateType $type) use ($locale) {
            return [
                'id' => $type->id,
                'name' => $type->localized('name', $locale),
                'description' => $type->localized('description', $locale),
                'placement' => $type->placement,
                'items' => $type->associates->map(
                    fn (Associate $associate) => self::associateItem($associate, $locale)
                )->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function associateItem(Associate $associate, string $locale): array
    {
        return [
            'id' => $associate->id,
            'name' => $associate->localized('name', $locale),
            'logo_url' => MediaResolver::url($associate->logo_path),
            'logo_alt' => $associate->localized('logo_alt', $locale),
            'link_url' => $associate->link_url,
        ];
    }
}
