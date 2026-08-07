<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Settings\Settings;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Per-tenant sitemap.xml and robots.txt.
 *
 * These run inside tenant context (registered in routes/tenant-web.php) so every
 * route() URL is generated on the tenant's CANONICAL host — url()->forceRootUrl()
 * was already set from the primary domain by TenancyServiceProvider. That means
 * the sitemap a custom domain serves advertises the custom domain's URLs, not
 * the subdomain's, which is exactly what search engines should index.
 *
 * The URL set is module-aware: a public page is only listed when its gating
 * module is installed for the tenant, so disabled sections never leak into the
 * sitemap.
 */
class TenantSeoController extends Controller
{
    public function sitemap(): Response
    {
        $now = Carbon::now()->toAtomString();
        $urls = [];

        // Home is always present.
        $urls[] = ['loc' => route('public.home'), 'priority' => '1.0', 'lastmod' => $now];

        // CMS-gated public pages.
        if (Settings::isModuleEnabled('cms_pages')) {
            foreach ([
                'public.about' => '0.7',
                'public.news' => '0.7',
                'public.notices' => '0.6',
                'public.members' => '0.6',
                'public.contact' => '0.5',
                'public.privacy' => '0.3',
                'public.terms' => '0.3',
            ] as $name => $priority) {
                if (Route::has($name)) {
                    $urls[] = ['loc' => route($name), 'priority' => $priority, 'lastmod' => $now];
                }
            }
        }

        foreach ([
            'media_gallery' => ['public.media' => '0.5'],
            'events' => ['public.events' => '0.6'],
            'downloads' => ['public.downloads' => '0.4'],
            'legal_documents' => ['public.legal' => '0.3'],
            'fund_raiser' => ['public.fundraiser' => '0.5'],
        ] as $module => $routes) {
            if (! Settings::isModuleEnabled($module)) {
                continue;
            }
            foreach ($routes as $name => $priority) {
                if (Route::has($name)) {
                    $urls[] = ['loc' => route($name), 'priority' => $priority, 'lastmod' => $now];
                }
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.PHP_EOL;
        foreach ($urls as $entry) {
            $xml .= '  <url>'.PHP_EOL;
            $xml .= '    <loc>'.htmlspecialchars($entry['loc'], ENT_XML1).'</loc>'.PHP_EOL;
            $xml .= '    <lastmod>'.$entry['lastmod'].'</lastmod>'.PHP_EOL;
            $xml .= '    <priority>'.$entry['priority'].'</priority>'.PHP_EOL;
            $xml .= '  </url>'.PHP_EOL;
        }
        $xml .= '</urlset>'.PHP_EOL;

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $body = "User-agent: *\n";
        $body .= "Allow: /\n";
        $body .= "Disallow: /admin\n";
        $body .= "Disallow: /dashboard\n";
        $body .= "Disallow: /login\n";
        $body .= "Disallow: /tenancy/assets\n";
        $body .= "\n";
        $body .= 'Sitemap: '.route('public.sitemap')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
