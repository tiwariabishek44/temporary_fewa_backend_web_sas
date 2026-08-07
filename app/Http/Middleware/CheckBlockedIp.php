<?php

namespace App\Http\Middleware;

use App\Services\Auth\LoginSecurityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckBlockedIp
{
    public function __construct(private readonly LoginSecurityService $securityService) {}

    public function handle(Request $request, Closure $next, string $guard = 'admin'): Response
    {
        $block = $this->securityService->getActiveBlock($request->ip(), $guard);

        if ($block === null) {
            return $next($request);
        }

        if ($block->isContactSupport()) {
            return response()->view('admin.auth.blocked-contact-support', [
                'ip' => $request->ip(),
            ], 403);
        }

        // Tier 1: block POST requests, let GET through with block info
        if ($request->isMethod('POST')) {
            return redirect()->route('admin.login.show');
        }

        $request->attributes->set('ip_block', $block);

        return $next($request);
    }
}
