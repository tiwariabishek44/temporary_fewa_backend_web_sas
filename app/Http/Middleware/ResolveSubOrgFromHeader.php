<?php

namespace App\Http\Middleware;

use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Task 9 (Sub-Orgs SP1 Phase A): dev/test-only sub-org resolution for the
 * TENANT API route group.
 *
 * `IdentifySubOrg` resolves a sub-org from the request HOST. It originally
 * only ran on the 'web' middleware group (see bootstrap/app.php); Sub-Orgs
 * Phase D task D3 also wired it into the tenant-API group (routes/tenant.php,
 * immediately before this middleware), so nested-host routing (e.g.
 * `uae.sotest.fewaoms.com/api/...`) now resolves a real sub-org for API
 * requests too. This middleware remains as the dev/test-only escape hatch:
 * it lets a test/dev client select a sub-org context explicitly via an
 * `X-Sub-Org` request header -- e.g. for exercising suborg-scoped API reads
 * against a plain (non-nested) tenant host, or from a client that can't set
 * a custom Host header. It runs AFTER IdentifySubOrg, so a header sent
 * alongside a nested host OVERRIDES the host-resolved sub-org.
 *
 * IMPORTANT (Phase D task D3 composition fix): before D3, this was the ONLY
 * middleware that could ever set SubOrgContext on the API group, so it
 * unconditionally cleared the context first -- protecting a long-lived
 * worker (Octane / persistent FPM) from a previous request's suborg leaking
 * into one that sends no header. Now that IdentifySubOrg (host-based) always
 * runs immediately before this middleware in the SAME request, that
 * unconditional reset would silently WIPE OUT every host-resolved sub-org on
 * any API request that doesn't also send the header -- i.e. it would make
 * D3's host-based API resolution a no-op for the common (headerless) case.
 * IdentifySubOrg's own "reset first" (it also runs first in the chain, on
 * EVERY request) already provides the worker-leak protection, so this
 * middleware only touches SubOrgContext when it has something to say about
 * the header: absent header => leave whatever IdentifySubOrg already decided
 * untouched; present header => this middleware's verdict (set on a valid
 * active suborg, else clear) wins, overriding the host-resolved value.
 *
 * ZERO-IMPACT GUARANTEE (unchanged): the header only ever sets SubOrgContext
 * when BOTH (a) the tenant's `suborgs` module is enabled
 * (Settings::isModuleEnabled) AND (b) the header value matches a real,
 * ACTIVE SubOrg (by slug). An invalid/unknown/suspended header value clears
 * back to master rather than silently keeping a host-resolved context, since
 * the caller explicitly asked to select a (failed) sub-org. No header at all
 * is a true no-op for every existing tenant (suborgs is default_install=
 * false) and every existing request that doesn't send it.
 *
 * Registered directly in the tenant-api route-group middleware array
 * (routes/tenant.php), AFTER InitializeTenancyByNestedHost + IdentifySubOrg
 * so the tenant DB connection (sub_orgs, app_settings) is already active --
 * never on the shared 'api' Laravel group, so central-domain API routes
 * (routes/api.php) never run this at all.
 */
class ResolveSubOrgFromHeader
{
    public const HEADER = 'X-Sub-Org';

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->header(self::HEADER);

        // No header: this middleware has nothing to say about sub-org
        // context. Pass through WITHOUT touching SubOrgContext, so
        // IdentifySubOrg's host-based resolution (runs immediately before
        // this middleware on the tenant-API group) is preserved for the
        // common headerless case. See the class docblock's "composition
        // fix" note -- this is a deliberate change from the pre-D3 (API-
        // group-only setter) behavior.
        if (! $slug) {
            return $next($request);
        }

        if (! Settings::isModuleEnabled('suborgs')) {
            SubOrgContext::clear();

            return $next($request);
        }

        $subOrg = SubOrg::query()->where('slug', $slug)->first();

        if ($subOrg === null || ! $subOrg->isActive()) {
            SubOrgContext::clear();

            return $next($request);
        }

        SubOrgContext::set($subOrg);

        return $next($request);
    }
}
