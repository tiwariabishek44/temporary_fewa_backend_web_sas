<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a public Cache-Control header to JSON GET responses for meta-style
 * endpoints whose payload is shared across all clients and tolerates a
 * short stale window (e.g. /api/v1/meta/config, /api/v1/site/ticker,
 * /api/v1/announcements). Defaults: max-age=60, stale-while-revalidate=300.
 *
 * Use as a route middleware: ->middleware('cache.public')
 * Or with overrides:        ->middleware('cache.public:30,120')
 *
 * Also emits `Vary: Accept-Language`. API endpoints resolve their locale via
 * App\Support\I18n\ApiLocale, which falls back to the `Accept-Language`
 * header when no `?lang=` is present — so two clients can hit the SAME URL and
 * correctly receive different bodies. Without `Vary`, a shared cache (CDN,
 * proxy) would store the first response and serve one locale's body to the
 * other locale's clients. `?lang=` remains the canonical, cache-friendliest
 * selector precisely because it segments on the URL instead.
 */
class PublicCacheControl
{
    public function handle(Request $request, Closure $next, int|string $maxAge = 60, int|string $swr = 300): Response
    {
        $response = $next($request);

        // Only annotate successful GETs — skip errors, redirects, mutations.
        if (! $request->isMethod('GET')) {
            return $response;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            return $response;
        }

        // Never publicly cache authenticated responses — those are per-user.
        if ($request->user()) {
            return $response;
        }

        $response->headers->set(
            'Cache-Control',
            sprintf('public, max-age=%d, stale-while-revalidate=%d', (int) $maxAge, (int) $swr),
        );

        // Locale is header-negotiable (see ApiLocale) — segment shared caches by
        // it so one locale's body is never served to the other's clients.
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
