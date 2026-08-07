<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initialize tenancy for any web request whose host resolves to a tenant.
 *
 * Stancl's middleware throws on central domains; Livewire registers its
 * /livewire/update and /livewire/upload-file routes globally with only
 * the `web` middleware group, so without this wrapper Livewire actions
 * on a tenant subdomain run in central context — file uploads land in
 * the central storage path and DB queries hit the central connection.
 *
 * This wrapper:
 *   - skips when tenancy is already initialized (idempotent for routes
 *     that explicitly add `InitializeTenancyByNestedHost`),
 *   - skips central domains (so superadmin/marketing keep working),
 *   - otherwise delegates to `InitializeTenancyByNestedHost` (Sub-Orgs SP1
 *     Phase D, task D2), which tries an exact full-host match first (so a
 *     nested sub-org host like `uae.sotest.fewaoms.com` boots the PARENT
 *     tenant) and falls back to stancl's unchanged leftmost-label subdomain
 *     matcher for every other host. This is one of TWO call sites that used
 *     to run stancl's InitializeTenancyByDomainOrSubdomain directly — the
 *     other is routes/tenant.php's own copy. See docs/superpowers/plans/
 *     2026-07-06-suborgs-phaseD-nested-host.md §2.2/§6 risk 2.
 */
class InitializeTenancyForWebRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if (tenancy()->initialized) {
            return $next($request);
        }

        $host = $request->getHost();
        $centralDomains = (array) config('tenancy.central_domains', []);

        if (in_array($host, $centralDomains, true)) {
            return $next($request);
        }

        return app(InitializeTenancyByNestedHost::class)->handle($request, $next);
    }
}
