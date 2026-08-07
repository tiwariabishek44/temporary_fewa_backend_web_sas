<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Tenancy\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function __construct(private readonly ImpersonationService $service) {}

    /**
     * Tenant-side landing for `/admin/impersonate?token=...`. Validates the
     * token (against the central impersonation_logs table), logs the
     * superadmin in as the tenant's primary admin, and stores impersonation
     * metadata on the session.
     */
    public function consume(Request $request): RedirectResponse
    {
        $token = (string) $request->query('token', '');

        if ($token === '') {
            return redirect()->route('admin.login.show')
                ->withErrors(['username' => 'Invalid impersonation token.']);
        }

        $result = $this->service->consumeToken($token, $request);

        if ($result === null) {
            return redirect()->route('admin.login.show')
                ->withErrors(['username' => 'Impersonation token is invalid or has expired.']);
        }

        $admin = AdminUser::find($result['admin_user_id']);
        if ($admin === null || ! $admin->is_active) {
            return redirect()->route('admin.login.show')
                ->withErrors(['username' => 'Tenant has no active admin to impersonate.']);
        }

        // If a real admin was logged in already on this browser, drop them.
        Auth::guard('admin')->logout();
        $request->session()->regenerate();

        Auth::guard('admin')->login($admin);

        $request->session()->put('impersonation', [
            'log_id' => $result['log_id'],
            'superadmin_id' => $result['superadmin_id'],
            'tenant_id' => $result['tenant_id'],
            'started_at' => now()->toIso8601String(),
        ]);

        $admin->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('admin.dashboard');
    }

    /**
     * Ends the impersonation session on the tenant side, stamps `ended_at`
     * on the central log, then redirects the browser back to the central
     * superadmin dashboard.
     */
    public function end(Request $request): RedirectResponse
    {
        $impersonation = $request->session()->get('impersonation');
        $returnUrl = null;

        if (is_array($impersonation) && isset($impersonation['log_id'])) {
            $logId = (int) $impersonation['log_id'];
            $log = \App\Models\ImpersonationLog::on('central')->find($logId);
            $returnUrl = $log?->return_url;

            $this->service->endSession($logId);
        }

        Auth::guard('admin')->logout();
        $request->session()->forget('impersonation');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($returnUrl === null) {
            // Fall back to the first configured central domain.
            $centralHost = config('tenancy.central_domains.0', $request->getHost());
            $scheme = $request->getScheme();
            $port = $request->getPort();
            $portSuffix = in_array($port, [80, 443], true) ? '' : ':' . $port;
            $returnUrl = sprintf('%s://%s%s/superadmin/impersonate/return', $scheme, $centralHost, $portSuffix);
        }

        return redirect()->away($returnUrl);
    }
}
