<?php

namespace App\Http\Middleware;

use App\Models\Domain;
use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves the current sub-organization from the request host, AFTER stancl
 * tenancy has already booted (so tenant() and the tenant DB connection are
 * active). Maps the host to a sub_org_id via the CENTRAL `domains` table
 * (Task 3's nullable `domains.sub_org_id`); when a suborg is resolved, loads
 * the SubOrg from the tenant DB and sets SubOrgContext so SubOrgScope + the
 * feed/API layers scope to it.
 *
 * A master host — no matching `domains` row, or one whose `sub_org_id` is
 * null — leaves the context null (SubOrgContext::clear() below), which is
 * exactly today's behavior.
 *
 * It resolves the FULL host itself rather than stancl's leftmost-label
 * subdomain matcher, via `InitializeTenancyByNestedHost` (Sub-Orgs Phase D
 * task D1/D2), which boots the correct PARENT tenant for a nested host like
 * `uae.sotest.fewaoms.com` before this middleware ever runs.
 *
 * Sub-Orgs Phase D task D3 wires this middleware into the tenant-API
 * middleware group too (`routes/tenant.php`), immediately after
 * `InitializeTenancyByNestedHost` and before `ResolveSubOrgFromHeader` (the
 * dev/test `X-Sub-Org` header hook). This middleware's "reset first" (below)
 * is what provides the worker-leak protection for the WHOLE API group now
 * (Octane / persistent FPM); `ResolveSubOrgFromHeader` deliberately does NOT
 * also reset unconditionally, so its absence of a header leaves whatever
 * this middleware just resolved from the host untouched — a header, when
 * present, overrides it. See `ResolveSubOrgFromHeader`'s docblock for the
 * full composition contract.
 *
 * Task D4 added the `Settings::isModuleEnabled('suborgs')` short-circuit
 * below (right after the central-host guard): a tenant with the module OFF
 * must be strictly zero-cost — no `domains` query, no `sub_orgs` query —
 * regardless of whatever `domains`/`sub_orgs` rows happen to still exist
 * (e.g. a tenant that had the module on and then disabled it). This is the
 * load-bearing guarantee for the SP1 rollback drill ("disable the module,
 * confirm everything reverts").
 */
class IdentifySubOrg
{
    public function handle(Request $request, Closure $next): Response
    {
        // Reset first, every request: the context holder is static, so on a
        // long-lived worker (Octane / persistent FPM) a previous request's
        // suborg could otherwise leak into a master request.
        SubOrgContext::clear();

        // Zero-cost on central hosts: no tenant is booted for the superadmin /
        // marketing / apex panels, so there is nothing to resolve — and this
        // also guarantees SubOrg::find() never runs against the central DB
        // (where sub_orgs doesn't exist). Tenant hosts fall through to the host
        // lookup below.
        if (tenant() === null) {
            return $next($request);
        }

        // Task D4: strict zero-cost when the tenant's suborgs module is off —
        // bail BEFORE the domains lookup (not just before SubOrg::find), so a
        // tenant that has never installed (or has since uninstalled) the
        // module pays no extra query at all for this middleware, however many
        // stale domains/sub_orgs rows it happens to carry. SubOrgContext is
        // already cleared above, so this leaves a clean master context.
        if (! Settings::isModuleEnabled('suborgs')) {
            return $next($request);
        }

        $host = $request->getHost();

        // Domain always targets the central connection (stancl CentralConnection),
        // so this lookup is correct even while a tenant DB is the active default.
        $domain = Domain::query()->where('domain', $host)->first();

        if ($domain === null) {
            $label = $this->hostWithoutBaseDomain($host);
            if ($label !== $host) {
                $domain = Domain::query()->where('domain', $label)->first();
            }
        }

        $subOrgId = $domain?->sub_org_id;

        // No suborg mapping => master context, unchanged from today.
        if ($subOrgId === null) {
            return $next($request);
        }

        // SubOrg lives in the already-booted tenant DB.
        $subOrg = SubOrg::find($subOrgId);

        if ($subOrg === null) {
            return $next($request);
        }

        if ($subOrg->isSuspended()) {
            // P4 replaces these with a branded suspended page. 403 for API
            // callers (JSON), 404 for the public web (don't reveal the host).
            throw $request->expectsJson()
                ? new AccessDeniedHttpException('This sub-organization is suspended.')
                : new NotFoundHttpException('This sub-organization is suspended.');
        }

        SubOrgContext::set($subOrg);

        return $next($request);
    }

    /**
     * Strip the platform base domain to get the stored label chain, e.g.
     * "ktm.acme.fewaoms.com" -> "ktm.acme" when app.domain is "fewaoms.com".
     * Returns the host unchanged when it does not end with the base domain
     * (so nothing matches and the request falls through to master context).
     */
    private function hostWithoutBaseDomain(string $host): string
    {
        $base = (string) config('app.domain');

        if ($base !== '' && str_ends_with($host, '.'.$base)) {
            return substr($host, 0, -strlen('.'.$base));
        }

        return $host;
    }
}
