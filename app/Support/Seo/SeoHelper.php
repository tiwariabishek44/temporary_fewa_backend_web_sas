<?php

namespace App\Support\Seo;

use App\Models\SeoMeta;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

class SeoHelper
{
    /**
     * Get SEO meta for current route
     */
    public static function forRoute(string $routeName, string $locale = 'en'): array
    {
        try {
            $seo = SeoMeta::where('route_name', $routeName)->first();
        } catch (QueryException) {
            // seo_meta is a tenant table. On an unresolved or orphaned domain the
            // request runs in central context where the table does not exist, so the
            // query throws a QueryException. Returning defaults here is deliberate
            // graceful degradation — the same pattern as Theme::all(). Real logic
            // bugs (wrong column names, etc.) will still surface via other paths.
            return self::defaults($locale);
        }

        if (! $seo) {
            return self::defaults($locale);
        }

        return self::format($seo, $locale);
    }

    /**
     * Get SEO meta for a model instance
     */
    public static function forModel($model, string $locale = 'en'): array
    {
        if (! $model || ! method_exists($model, 'seoMeta')) {
            return self::defaults($locale);
        }

        try {
            $seo = $model->seoMeta;
        } catch (QueryException) {
            // seo_meta is a tenant table. On an unresolved or orphaned domain the
            // request runs in central context where the table does not exist, so the
            // relation access throws a QueryException. Returning defaults here is
            // deliberate graceful degradation — the same pattern as Theme::all().
            return self::defaults($locale);
        }

        if (! $seo) {
            return self::defaults($locale);
        }

        return self::format($seo, $locale);
    }

    /**
     * Format SEO meta for output
     */
    protected static function format(SeoMeta $seo, string $locale): array
    {
        $data = $seo->forLocale($locale);

        // Ensure images are full URLs
        if (! empty($data['og_image']) && ! filter_var($data['og_image'], FILTER_VALIDATE_URL)) {
            $data['og_image'] = asset('storage/'.$data['og_image']);
        }

        if (! empty($data['twitter_image']) && ! filter_var($data['twitter_image'], FILTER_VALIDATE_URL)) {
            $data['twitter_image'] = asset('storage/'.$data['twitter_image']);
        }

        // Set current URL as canonical if not set
        if (empty($data['canonical_url'])) {
            $data['canonical_url'] = url()->current();
        }

        return $data;
    }

    /**
     * Default SEO values
     */
    /**
     * The tenant organisation's display name for the active locale, falling
     * back across locales and finally to config('app.name'). Used for SEO
     * titles and og:site_name so each tenant brands its own pages instead of
     * the platform name.
     */
    public static function siteName(string $locale = 'en'): string
    {
        $key = $locale === 'ne' ? 'org.name_ne' : 'org.name_en';
        $name = \App\Support\Settings\Settings::get($key);

        if (empty($name)) {
            $name = \App\Support\Settings\Settings::get('org.name_en')
                ?: \App\Support\Settings\Settings::get('org.name_ne');
        }

        return $name ?: (string) config('app.name', 'Fewa Organization Management System');
    }

    protected static function defaults(string $locale): array
    {
        $orgName = self::siteName($locale);
        $description = $locale === 'ne'
            ? 'फेवा संगठन व्यवस्थापन प्रणाली - आधिकारिक संस्था'
            : 'Official organization management system';

        return [
            'meta_title' => $orgName,
            'meta_description' => $description,
            'meta_keywords' => '',
            'og_title' => $orgName,
            'og_description' => $description,
            'og_image' => asset('images/og-default.jpg'),
            'og_type' => 'website',
            'og_locale' => $locale === 'ne' ? 'ne_NP' : 'en_US',
            'twitter_title' => $orgName,
            'twitter_description' => $description,
            'twitter_image' => asset('images/twitter-default.jpg'),
            'twitter_card' => 'summary_large_image',
            'twitter_site' => '',
            'twitter_creator' => '',
            'canonical_url' => url()->current(),
            'no_index' => false,
            'no_follow' => false,
        ];
    }

    /**
     * Generate breadcrumbs for a route
     */
    public static function breadcrumbs(string $routeName, array $params = []): array
    {
        $breadcrumbs = [
            [
                'label' => __('nav.public.home'),
                'url' => route('public.home'),
            ],
        ];

        $breadcrumbMap = [
            'public.about' => [
                ['label' => __('nav.public.about'), 'url' => null],
            ],
            'public.news' => [
                ['label' => __('nav.public.news'), 'url' => null],
            ],
            'public.news.show' => [
                ['label' => __('nav.public.news'), 'url' => route('public.news')],
                ['label' => $params['title'] ?? __('nav.public.news_detail'), 'url' => null],
            ],
            'public.notices' => [
                ['label' => __('nav.public.notices'), 'url' => null],
            ],
            'public.notices.show' => [
                ['label' => __('nav.public.notices'), 'url' => route('public.notices')],
                ['label' => $params['title'] ?? __('nav.public.notice_detail'), 'url' => null],
            ],
            'public.members' => [
                ['label' => __('nav.public.members'), 'url' => null],
            ],
            'public.media' => [
                ['label' => __('nav.public.media'), 'url' => null],
            ],
            'public.media.show' => [
                ['label' => __('nav.public.media'), 'url' => route('public.media')],
                ['label' => $params['title'] ?? __('nav.public.album'), 'url' => null],
            ],
            'public.prices' => [
                ['label' => __('nav.public.prices'), 'url' => null],
            ],
            'public.contact' => [
                ['label' => __('nav.public.contact'), 'url' => null],
            ],
            'public.privacy' => [
                ['label' => __('nav.public.privacy'), 'url' => null],
            ],
            'public.terms' => [
                ['label' => __('nav.public.terms'), 'url' => null],
            ],
        ];

        if (isset($breadcrumbMap[$routeName])) {
            $breadcrumbs = array_merge($breadcrumbs, $breadcrumbMap[$routeName]);
        }

        return $breadcrumbs;
    }
}
