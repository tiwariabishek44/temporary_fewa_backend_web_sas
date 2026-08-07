<?php

namespace App\Support\Seo;

use App\Models\MediaAlbum;
use App\Models\News;
use App\Models\Notice;

class SitemapGenerator
{
    /**
     * Generate sitemap.xml
     */
    public static function generate(): bool
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        // Add static pages
        $staticPages = [
            ['route' => 'public.home', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['route' => 'public.about', 'priority' => '0.9', 'changefreq' => 'monthly'],
            ['route' => 'public.news', 'priority' => '0.9', 'changefreq' => 'daily'],
            ['route' => 'public.notices', 'priority' => '0.9', 'changefreq' => 'daily'],
            ['route' => 'public.members', 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['route' => 'public.media', 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['route' => 'public.prices', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['route' => 'public.contact', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['route' => 'public.privacy', 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['route' => 'public.terms', 'priority' => '0.3', 'changefreq' => 'yearly'],
        ];

        foreach ($staticPages as $page) {
            $xml .= self::urlEntry(
                route($page['route']),
                now()->toIso8601String(),
                $page['changefreq'],
                $page['priority']
            );
        }

        // Add news articles
        News::query()
            ->where('status', 'published')
            ->latest('published_at')
            ->get()
            ->each(function (News $news) use (&$xml) {
                $xml .= self::urlEntry(
                    route('public.news.show', $news->slug),
                    $news->updated_at->toIso8601String(),
                    'monthly',
                    '0.7'
                );
            });

        // Add notices
        Notice::query()
            ->where('status', 'published')
            ->latest('published_at')
            ->get()
            ->each(function (Notice $notice) use (&$xml) {
                $xml .= self::urlEntry(
                    route('public.notices.show', $notice->id),
                    $notice->updated_at->toIso8601String(),
                    'monthly',
                    '0.6'
                );
            });

        // Add media albums
        MediaAlbum::query()
            ->where('status', 'published')
            ->latest('published_at')
            ->get()
            ->each(function (MediaAlbum $album) use (&$xml) {
                $xml .= self::urlEntry(
                    route('public.media.show', ['mediaAlbum' => $album->id, 'slug' => $album->slug]),
                    $album->updated_at->toIso8601String(),
                    'monthly',
                    '0.5'
                );
            });

        $xml .= '</urlset>';

        // Save to public directory
        try {
            file_put_contents(public_path('sitemap.xml'), $xml);

            return true;
        } catch (\Exception $e) {
            logger()->error('Failed to generate sitemap: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Format a URL entry for sitemap
     */
    protected static function urlEntry(string $url, string $lastmod, string $changefreq, string $priority): string
    {
        return sprintf(
            '<url><loc>%s</loc><lastmod>%s</lastmod><changefreq>%s</changefreq><priority>%s</priority></url>',
            htmlspecialchars($url),
            $lastmod,
            $changefreq,
            $priority
        );
    }

    /**
     * Check if sitemap exists
     */
    public static function exists(): bool
    {
        return file_exists(public_path('sitemap.xml'));
    }

    /**
     * Get sitemap last modified time
     */
    public static function lastModified(): ?string
    {
        if (! self::exists()) {
            return null;
        }

        return date('Y-m-d H:i:s', filemtime(public_path('sitemap.xml')));
    }
}
