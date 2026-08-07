<?php

namespace App\Support\Legal;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use App\Support\Domains\CanonicalHost;

/**
 * Builds the guaranteed-public HTTPS URLs for a tenant's legal documents,
 * suitable for pasting into the Google Play Store console. The URL is rooted at
 * the tenant's canonical FQDN so it resolves even when the tenant never set up
 * their public website CMS.
 *
 * IMPORTANT: the central `domains` table stores two shapes (see
 * App\Support\Domains\CanonicalHost): a bare subdomain LABEL (no dot, e.g.
 * "test") and a full custom hostname (has a dot, e.g. "club.example.org"). A
 * bare label MUST be expanded to "<label>.<app.domain>" — otherwise the link
 * comes out as "https://test/..." instead of "https://test.fewaoms.com/...".
 * We delegate host construction to CanonicalHost so this surface agrees with
 * tenancy's app.url / SEO canonical host (the single source of truth).
 */
class LegalDocumentLink
{
    /** Public path for each document type. */
    public const PATHS = [
        TenantLegalDocument::TYPE_PRIVACY => '/legal/privacy-policy',
        TenantLegalDocument::TYPE_TERMS => '/legal/terms-and-conditions',
    ];

    /**
     * Absolute https:// URL for a tenant's legal document of the given type, or
     * null when the tenant has no domain on record yet.
     */
    public static function urlFor(Tenant $tenant, string $type): ?string
    {
        $path = self::PATHS[$type] ?? null;
        if ($path === null) {
            return null;
        }

        $host = self::canonicalHost($tenant);
        if ($host === null || $host === '') {
            return null;
        }

        return 'https://'.$host.$path;
    }

    /**
     * Resolve the tenant's canonical public FQDN.
     *
     * Domain-row selection prefers, in order: the canonical-eligible primary
     * (verified + ssl-active), then any primary, then a verified custom (dotted)
     * host, then the first row. The chosen row is then expanded through
     * CanonicalHost so a bare subdomain label becomes a real FQDN.
     */
    public static function canonicalHost(Tenant $tenant): ?string
    {
        $domain = self::pickDomain($tenant);
        if ($domain === null) {
            return null;
        }

        return CanonicalHost::hostFor($domain, (string) config('app.domain', 'fewaoms.com'));
    }

    private static function pickDomain(Tenant $tenant): ?Domain
    {
        $domains = $tenant->domains()->get();
        if ($domains->isEmpty()) {
            return null;
        }

        // 1. A primary domain that is fully canonical-eligible (verified + TLS).
        $eligiblePrimary = $domains->first(
            fn (Domain $d) => $d->is_primary && $d->isCanonicalEligible()
        );
        if ($eligiblePrimary !== null) {
            return $eligiblePrimary;
        }

        // 2. Any primary domain (subdomain labels are stored as primary and get
        //    expanded to an FQDN by CanonicalHost).
        $primary = $domains->first(fn (Domain $d) => (bool) $d->is_primary);
        if ($primary !== null) {
            return $primary;
        }

        // 3. A verified custom hostname (contains a dot) — already an FQDN.
        $verifiedFqdn = $domains->first(
            fn (Domain $d) => str_contains((string) $d->domain, '.') && $d->isCanonicalEligible()
        );
        if ($verifiedFqdn !== null) {
            return $verifiedFqdn;
        }

        // 4. Fall back to the first row on record.
        return $domains->first();
    }
}
