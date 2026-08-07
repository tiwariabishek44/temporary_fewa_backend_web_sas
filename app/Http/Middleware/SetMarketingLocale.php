<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Marketing-side locale resolver.
 *
 * Resolution order: ?lang query → marketing_locale cookie → app default.
 * Applies on every central-domain request that goes through the marketing
 * routes group, so the public site, signup form, and emails sent from
 * within the request lifecycle all agree on locale.
 */
class SetMarketingLocale
{
    public function handle(Request $request, Closure $next)
    {
        $supported = ['en', 'ne'];
        $locale = null;

        $queryLocale = $request->query('lang');
        if (is_string($queryLocale) && in_array($queryLocale, $supported, true)) {
            $locale = $queryLocale;
            cookie()->queue(cookie('marketing_locale', $locale, 60 * 24 * 365));
        }

        if ($locale === null) {
            $cookieLocale = $request->cookie('marketing_locale');
            if (is_string($cookieLocale) && in_array($cookieLocale, $supported, true)) {
                $locale = $cookieLocale;
            }
        }

        if ($locale !== null) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
