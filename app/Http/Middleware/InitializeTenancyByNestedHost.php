<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Domain;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sub-Orgs SP1 Phase D (task D1): tenancy-identification middleware that
 * makes a NESTED sub-org host — e.g. `uae.sotest.fewaoms.com` — boot the
 * PARENT tenant (`sotest`), instead of stancl's leftmost-label subdomain
 * matcher mis-resolving it as a top-level tenant `uae`.
 *
 * Every nested sub-org host is registered as a full-host row in the central
 * `domains` table the moment the sub-org is created (SubOrgObserver::created(),
 * task D8) — `tenant_id` = the PARENT tenant, `domain` = the full nested host,
 * `sub_org_id` = the sub-org. `InitializeTenancyByDomain` resolves tenants via
 * an EXACT `where('domain', $host)` lookup (see stancl's DomainTenantResolver),
 * so pointing it at that full-host row boots the correct parent tenant. This
 * class is a narrow, additive wrapper: try the exact full-host match first;
 * only when no such row exists does it fall back to stancl's UNCHANGED
 * leftmost-label subdomain matcher (`InitializeTenancyByDomainOrSubdomain`),
 * which is exactly today's behavior for every other kind of host (plain
 * subdomain, verified custom domain, central host, unknown host).
 *
 * Custom domains are unaffected: they were already registered as full-host
 * rows, so they already resolved via the exact-match path today — this class
 * just makes that the FIRST thing tried, for every host, rather than only for
 * hosts that fail the "is this a central-domain subdomain" check.
 *
 * Task D2 wires this class into BOTH web call sites that used to run
 * `InitializeTenancyByDomainOrSubdomain` directly — `InitializeTenancyForWebRequests`
 * (the global `web`-group wrapper) AND `routes/tenant.php`'s own copy (web +
 * API arrays) — plus keeps it in stancl's tenancy-middleware priority list.
 * Missing either site would leave that site running the old buggy leftmost-
 * label logic for nested hosts (the #1 implementation footgun for this task).
 */
class InitializeTenancyByNestedHost
{
    /**
     * The two stancl delegates are resolved from the container INSIDE handle()
     * (not constructor-injected) on purpose. `withoutMiddleware([Initialize
     * TenancyByDomainOrSubdomain::class])` — used by several existing HTTP-smoke
     * tests — binds a no-op anonymous class for that abstract; a typed
     * constructor param (`InitializeTenancyByDomainOrSubdomain $x`) would then
     * receive that non-matching stub and throw a TypeError at resolution time.
     * Resolving via app() sidesteps that AND makes withoutMiddleware behave
     * correctly: app() returns the no-op, so this wrapper delegates to a no-op
     * (= "middleware skipped"), exactly the test's intent. Production is
     * unchanged — the container resolves the real middleware with its deps.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Idempotent: on the web path this middleware runs twice per request
        // (the InitializeTenancyForWebRequests wrapper, then routes/tenant.php's
        // own copy). Once tenancy is live the second pass no-ops instead of
        // re-querying — strictly better than today's double-resolve.
        if (tenancy()->initialized) {
            return $next($request);
        }

        // Domain always targets stancl's CentralConnection, so this exact
        // lookup is correct even before tenancy is initialized.
        if (Domain::query()->where('domain', $request->getHost())->exists()) {
            return app(InitializeTenancyByDomain::class)->handle($request, $next);
        }

        return app(InitializeTenancyByDomainOrSubdomain::class)->handle($request, $next);
    }
}
