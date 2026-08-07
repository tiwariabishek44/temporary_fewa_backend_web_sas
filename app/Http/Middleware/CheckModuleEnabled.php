<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModuleEnabled
{
    /**
     * Module gate for tenant routes.
     *
     * Delegates entirely to Settings::isModuleEnabled(), which composes the
     * install state (app_settings mirror → tenant_module pivot → config
     * default) with the SECTOR gate: a specialty module (default_install=false)
     * is enabled only when the tenant's current sector permits it, while core
     * modules (default_install=true) are exempt. Removing a specialty module
     * from a tenant's sector therefore 404s its routes here — sector
     * enforcement is now live on every request, not only at install time.
     *
     * No tenant_module install-only fallback is applied: it would re-enable
     * out-of-sector modules and defeat the gate (the pivot is already read as
     * part of the install state inside isModuleEnabled()).
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! Settings::isModuleEnabled($module)) {
            // The DENY decision and its status codes are unchanged (403 for the
            // API, 404 for web). Only the response BODY is made user-facing:
            // the previous developer-phrased, untranslated string ("The chats
            // module is not installed.") was rendered verbatim by the mobile
            // app, which is what surfaced as a raw "Forbidden" to end users.
            if ($request->expectsJson() || $request->is('api/*')) {
                return ApiResponse::error(
                    // Stable machine code — clients branch on this, never on the
                    // human message, which is translated and may change.
                    code: 'module_unavailable',
                    message: __('errors.module_unavailable'),
                    details: ['module' => $module],
                    status: 403,
                );
            }

            abort(404);
        }

        return $next($request);
    }
}
