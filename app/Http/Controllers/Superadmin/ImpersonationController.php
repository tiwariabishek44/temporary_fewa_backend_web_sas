<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Tenancy\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function __construct(private readonly ImpersonationService $service) {}

    /**
     * Issue a fresh token and redirect the superadmin's browser to the
     * tenant's primary domain to consume it.
     */
    public function start(Request $request): RedirectResponse
    {
        // Route is wrapped in {centraldomain}/superadmin/tenants/{tenant}/...,
        // so positional argument injection collides with the domain parameter.
        // Read by name from the matched route to be explicit.
        $tenantId = (string) $request->route('tenant');
        $tenant = Tenant::on('central')->findOrFail($tenantId);

        $superadmin = Auth::guard('superadmin')->user();
        abort_unless($superadmin !== null, 403);

        try {
            $log = $this->service->issueToken($superadmin, $tenant, $request);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('superadmin.tenants.show', $tenant)
                ->with('error', $e->getMessage());
        }

        $domain = $tenant->domains()->where('is_primary', true)->first()
            ?? $tenant->domains()->orderBy('id')->first();

        $host = $this->resolveHost($domain->domain, $request);
        $scheme = $request->getScheme();
        $port = $request->getPort();
        $portSuffix = in_array($port, [80, 443], true) ? '' : ':' . $port;

        $url = sprintf('%s://%s%s/admin/impersonate?token=%s', $scheme, $host, $portSuffix, $log->token);

        return redirect()->away($url);
    }

    /**
     * Landing page after a tenant-side impersonation session ends. We just
     * route the superadmin back into their dashboard with a flash message;
     * `ended_at` was already stamped server-side when the tenant cleared
     * the admin session.
     */
    public function returned(Request $request): RedirectResponse
    {
        return redirect()
            ->route('superadmin.dashboard')
            ->with('message', 'Impersonation session ended.');
    }

    /**
     * Stancl stores subdomains as a bare label (e.g. `org1`) when the tenant
     * lives under a wildcard. For custom domains the full host is stored.
     * We append the central host suffix only when the stored value is a
     * single label.
     */
    private function resolveHost(string $stored, Request $request): string
    {
        if (str_contains($stored, '.')) {
            return $stored;
        }

        return $stored . '.' . $request->getHost();
    }
}
