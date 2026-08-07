<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if ($tenant !== null && $tenant->isSuspended()) {
            return response()->view('errors.tenant-suspended', [
                'tenant' => $tenant,
            ], 503);
        }

        return $next($request);
    }
}
