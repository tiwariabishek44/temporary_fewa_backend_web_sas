<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Domain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the canonical host for tenant traffic:
 *
 *   1. If the current host is a configured central domain, do NOTHING — the
 *      superadmin/marketing panel must never be redirected to a tenant domain.
 *   2. If the active tenant has a verified, SSL-active primary CUSTOM domain,
 *      301-redirect any other tenant host (e.g. the original `<slug>.oms.saas`
 *      subdomain) to that custom domain.
 *   3. Strip a leading `www.` from the canonical host (configurable).
 *   4. Force https (configurable; disabled in local/testing via env).
 *
 * The redirect decision is isolated in resolveTarget() so it is unit-testable
 * without booting tenancy or hitting DNS.
 *
 * IMPORTANT: this middleware is registered ONLY on the tenant route groups
 * (routes/tenant.php), AFTER tenancy initialization, so tenant() is resolvable
 * and central routes are structurally excluded as a second line of defence on
 * top of the central-domain guard in resolveTarget().
 *
 * Sub-Orgs Phase D security-review fix #3: a live nested sub-org host (e.g.
 * `uae.acme.oms.saas`) must NEVER be 301'd to the tenant's canonical custom
 * domain -- that would silently drop the sub-org scope and land the visitor
 * on the PARENT tenant's root instead. handle() detects this by checking
 * whether the request host is registered as a `domains` row with a non-null
 * `sub_org_id` (this middleware runs on the `web` group BEFORE IdentifySubOrg,
 * so `current_sub_org()` is not yet reliably set at this point -- the domains
 * lookup is the authoritative check; current_sub_org() is consulted too, as a
 * defence-in-depth belt-and-suspenders for any call site where it IS already
 * resolved). When exempted, `$canonicalHost` is passed as null into
 * resolveTarget() -- suborg hosts still get the same https-upgrade/www-strip
 * treatment as any other host, only the "redirect to a DIFFERENT (canonical)
 * host" leg is suppressed for them.
 */
class RedirectToCanonicalDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $canonicalHost = $this->isLiveSuborgHost($request) ? null : $this->canonicalCustomHost();

        $target = $this->resolveTarget($request, $canonicalHost);

        if ($target !== null && $target !== $request->fullUrl()) {
            return redirect()->away($target, 301);
        }

        return $next($request);
    }

    /**
     * True when the current request host is a live sub-org's nested host --
     * either because a `domains` row for this exact host carries a non-null
     * `sub_org_id`, or because `current_sub_org()` has already been resolved
     * by the time this middleware runs.
     */
    private function isLiveSuborgHost(Request $request): bool
    {
        if (function_exists('current_sub_org') && current_sub_org() !== null) {
            return true;
        }

        return Domain::query()
            ->where('domain', $request->getHost())
            ->whereNotNull('sub_org_id')
            ->exists();
    }

    /**
     * Resolve where this request should be 301'd to, or null if it should be
     * served as-is.
     *
     * @param  string|null  $canonicalCustomHost  the tenant's verified primary
     *                                            custom host (e.g. "club.example.org"), or null if the tenant has
     *                                            no canonical custom domain yet.
     */
    public function resolveTarget(Request $request, ?string $canonicalCustomHost): ?string
    {
        $host = $request->getHost();

        // 1. Central domains are sacrosanct — never redirect them.
        if (in_array($host, (array) config('tenancy.central_domains', []), true)) {
            return null;
        }

        $forceHttps = (bool) config('custom_domain.force_https', true);
        $stripWww = config('custom_domain.www_policy', 'strip') === 'strip';
        $redirectToCanonical = (bool) config('custom_domain.redirect_to_canonical', true);

        $targetHost = $host;

        // 2. Redirect to the canonical custom domain when one exists and we are
        //    not already on it (matching apex, ignoring a leading www).
        if ($redirectToCanonical && $canonicalCustomHost !== null) {
            $bareHost = $stripWww ? preg_replace('/^www\./', '', $host) : $host;
            if ($bareHost !== $canonicalCustomHost) {
                $targetHost = $canonicalCustomHost;
            } else {
                $targetHost = $bareHost;
            }
        } elseif ($stripWww && str_starts_with($host, 'www.')) {
            // 3. www-strip even without a custom domain.
            $targetHost = substr($host, 4);
        }

        $targetScheme = $forceHttps ? 'https' : $request->getScheme();

        // No change required?
        if ($targetHost === $host && $targetScheme === $request->getScheme()) {
            return null;
        }

        return $this->buildUrl($request, $targetScheme, $targetHost);
    }

    private function buildUrl(Request $request, string $scheme, string $host): string
    {
        $port = $request->getPort();
        // Only preserve an explicit, non-standard port. A port that is standard
        // for the ORIGINAL scheme (80 for http, 443 for https) was implicit and
        // must be dropped — otherwise upgrading http:80 -> https would emit the
        // bogus authority "host:80".
        $isImplicit = ($request->getScheme() === 'http' && $port === 80)
            || ($request->getScheme() === 'https' && $port === 443)
            || $port === null;
        $authority = $host.($isImplicit ? '' : ':'.$port);

        $path = $request->getRequestUri(); // path + query string

        return $scheme.'://'.$authority.$path;
    }

    /**
     * The active tenant's verified, SSL-active primary CUSTOM domain host, or
     * null. A subdomain that merely lives under a central domain is not a
     * "custom" canonical host, so we only treat a primary domain as canonical
     * when it is a full custom hostname (i.e. NOT a bare tenant subdomain).
     */
    private function canonicalCustomHost(): ?string
    {
        if (! function_exists('tenant') || tenant() === null) {
            return null;
        }

        $primary = Domain::query()
            ->where('tenant_id', tenant()->getTenantKey())
            ->where('is_primary', true)
            ->first();

        if ($primary === null || ! $primary->isCanonicalEligible()) {
            return null;
        }

        // Bare subdomains are stored as the label only (e.g. "acme"); custom
        // domains are stored as full hostnames containing a dot. Only the
        // latter act as a canonical custom host.
        if (! str_contains($primary->domain, '.')) {
            return null;
        }

        return $primary->domain;
    }
}
