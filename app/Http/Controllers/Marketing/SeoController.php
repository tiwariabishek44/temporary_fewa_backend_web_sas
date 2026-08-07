<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use App\Models\Plan;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = [];
        $now = Carbon::now()->toAtomString();

        // Always-on routes.
        $urls[] = ['loc' => route('marketing.home'), 'priority' => '1.0', 'lastmod' => $now];
        $urls[] = ['loc' => route('marketing.pricing'), 'priority' => '0.9', 'lastmod' => $now];
        $urls[] = ['loc' => route('marketing.contact.show'), 'priority' => '0.6', 'lastmod' => $now];
        $urls[] = ['loc' => route('marketing.signup.show'), 'priority' => '0.7', 'lastmod' => $now];

        // CMS-managed pages — only emit ones that are actually published.
        foreach (['about', 'terms', 'privacy'] as $slug) {
            $page = LandingPage::query()->published()->where('slug', $slug)->first();
            if ($page === null) {
                continue;
            }

            $route = match ($slug) {
                'about' => 'marketing.about',
                'terms' => 'marketing.terms',
                'privacy' => 'marketing.privacy',
                default => null,
            };

            if ($route === null) {
                continue;
            }

            $urls[] = [
                'loc' => route($route),
                'priority' => '0.5',
                'lastmod' => optional($page->updated_at)->toAtomString() ?? $now,
            ];
        }

        // Each public plan deep-links into the signup form with the plan preselected.
        foreach (Plan::query()->public()->get() as $plan) {
            $urls[] = [
                'loc' => route('marketing.signup.show', ['plan' => $plan->id]),
                'priority' => '0.5',
                'lastmod' => optional($plan->updated_at)->toAtomString() ?? $now,
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        foreach ($urls as $entry) {
            $xml .= '  <url>' . PHP_EOL;
            $xml .= '    <loc>' . htmlspecialchars($entry['loc'], ENT_XML1) . '</loc>' . PHP_EOL;
            $xml .= '    <lastmod>' . $entry['lastmod'] . '</lastmod>' . PHP_EOL;
            $xml .= '    <priority>' . $entry['priority'] . '</priority>' . PHP_EOL;
            $xml .= '  </url>' . PHP_EOL;
        }
        $xml .= '</urlset>' . PHP_EOL;

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $sitemapUrl = route('marketing.sitemap');

        $body = "User-agent: *\n";
        $body .= "Allow: /\n";
        $body .= "Disallow: /superadmin\n";
        $body .= "Disallow: /signup/verify\n";
        $body .= "Disallow: /signup/progress\n";
        $body .= "Disallow: /signup/status\n";
        $body .= "Disallow: /signup/sent\n";
        $body .= "\n";
        $body .= 'Sitemap: ' . $sitemapUrl . "\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
