<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks destructive admin actions while a superadmin is impersonating
 * a tenant admin. Currently guards password changes and RBAC writes —
 * the surface area we explicitly disallow per Phase 6 spec.
 */
class BlockDuringImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('impersonation')) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'errors' => [[
                'code' => 'IMPERSONATION_FORBIDDEN',
                'message' => 'This action is not allowed while impersonating a tenant.',
            ]],
        ], 403);
    }
}
