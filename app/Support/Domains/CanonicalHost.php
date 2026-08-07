<?php

declare(strict_types=1);

namespace App\Support\Domains;

use App\Models\Domain;

/**
 * Resolves the canonical base URL for a tenant from its primary domain row.
 *
 * Two storage shapes coexist in the central `domains` table:
 *   - bare subdomain label (no dot), e.g. "acme"  -> "acme.<app.domain>"
 *   - full custom hostname (has a dot), e.g. "club.example.org" -> used as-is.
 *
 * A custom domain is only treated as canonical once it is verified AND its TLS
 * cert is active (Domain::isCanonicalEligible). Otherwise we fall back to the
 * subdomain so the site keeps working on a host we know already has TLS.
 *
 * This is the single source of truth shared by TenancyServiceProvider (app.url
 * / forceRootUrl / asset disk URL) and the SEO layer (canonical_url, og:url),
 * so every surface agrees on the host.
 */
class CanonicalHost
{
    /**
     * Build the canonical base URL (scheme + host[:port]) for a tenant's
     * primary domain.
     *
     * @param  string  $scheme  current request scheme (http|https)
     * @param  string  $baseDomain  config('app.domain'), used for subdomains
     * @param  int|null  $port  current request port (for non-standard dev ports)
     */
    public static function baseUrlFor(Domain $primary, string $scheme, string $baseDomain, ?int $port = null): string
    {
        $host = self::hostFor($primary, $baseDomain);

        $isStandardPort = $port === null
            || ($scheme === 'http' && $port === 80)
            || ($scheme === 'https' && $port === 443);

        return $scheme.'://'.$host.($isStandardPort ? '' : ':'.$port);
    }

    /**
     * The bare canonical host for a tenant's primary domain.
     */
    public static function hostFor(Domain $primary, string $baseDomain): string
    {
        // A verified + ssl-active full hostname (contains a dot) is a custom
        // domain and is used verbatim. Anything else is a subdomain label.
        if (str_contains($primary->domain, '.') && $primary->isCanonicalEligible()) {
            return $primary->domain;
        }

        // Subdomains (or not-yet-eligible custom domains stored as labels) are
        // suffixed with the platform base domain.
        if (! str_contains($primary->domain, '.')) {
            return $primary->domain.'.'.$baseDomain;
        }

        // Custom hostname that isn't yet canonical-eligible: still serve it on
        // the hostname itself (it resolved here), but it won't be advertised as
        // canonical by the redirect middleware until verified + ssl active.
        return $primary->domain;
    }
}
