<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defence-in-depth against cross-tenant session reuse.
 *
 * On first use, the active session is pinned to the current tenant (or null
 * for the central domain). On every subsequent request the pin is compared
 * to the host's resolved tenant — a mismatch means the session cookie was
 * minted on another tenant and has been replayed here. We invalidate it,
 * force a guard logout, and bounce the request to the right login screen.
 *
 * Belt for the SESSION_DOMAIN-host-only braces: prevents regression if
 * SESSION_DOMAIN ever drifts back to a wildcard, and is the only barrier
 * if a shared session store (Redis without RedisTenancyBootstrapper, an
 * external SSO, etc.) is ever reintroduced.
 */
class EnsureSessionTenantMatches
{
    private const SESSION_KEY = '_tenant_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $expected = function_exists('tenant') && tenant() !== null ? (string) tenant('id') : null;

        if (! $session->has(self::SESSION_KEY)) {
            $session->put(self::SESSION_KEY, $expected);

            return $next($request);
        }

        if ($session->get(self::SESSION_KEY) === $expected) {
            return $next($request);
        }

        foreach (['admin', 'web', 'superadmin'] as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::guard($guard)->logout();
            }
        }

        $session->invalidate();
        $session->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'errors' => [['code' => 'SESSION_TENANT_MISMATCH', 'message' => 'Session does not belong to this tenant.']],
            ], 401);
        }

        $loginRoute = str_starts_with($request->path(), 'admin')
            ? 'admin.login.show'
            : 'login';

        return redirect()->guest(route($loginRoute));
    }
}
