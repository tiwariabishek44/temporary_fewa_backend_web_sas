<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use App\Support\Medicines\CatalogVisibility;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Medicine Catalog v2 §7.3 — the public-visibility gate, as ROUTE middleware.
 *
 * Usage: `->middleware('medicines.visible:generic_library')`.
 *
 * ## Why middleware and not a view condition
 * A flag that only hides a section in Blade is not a gate — the controller has
 * already loaded and (on the API) already serialised the rows. Sitting in front
 * of the controller, this refuses the request before any catalog row is read, so
 * "off" means UNREACHABLE rather than "not currently painted".
 *
 * ## Status codes — deliberately CheckModuleEnabled's
 * 403 + envelope for the API, 404 for web. Same shape as the module gate one
 * layer up, so a client that already branches on `module_unavailable` handles
 * this identically. 404 on web is also the honest answer: to an anonymous
 * visitor of a tenant that switched the library off, the page does not exist.
 * Neither status distinguishes "flag off" from "no such brand", so the gate is
 * not an existence oracle for catalog slugs.
 *
 * ## Composition
 * ALWAYS stacked behind `module:medicines`, never instead of it — a tenant
 * without the module must 404 whatever the flags say.
 */
class EnsureMedicineCatalogVisible
{
    public function handle(Request $request, Closure $next, string $flag): Response
    {
        // A typo'd flag would otherwise be denied silently and forever (unknown
        // key → isPubliclyVisible() false → every anonymous request 404s) while
        // authenticated developers see a perfectly working page. Fail LOUDLY at
        // the boundary instead; the route list is code, not user input.
        if (! CatalogVisibility::isPageFlag($flag)) {
            throw new InvalidArgumentException(
                "medicines.visible: [{$flag}] is not a page-level visibility flag. Expected one of: "
                .implode(', ', CatalogVisibility::pageFlags()).'.'
            );
        }

        if (! CatalogVisibility::allows($flag, $request)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return ApiResponse::error(
                    // Stable machine code — clients branch on this, never on the
                    // translated human message.
                    code: 'medicines_not_public',
                    message: __('medicines.public.not_available'),
                    details: ['flag' => $flag],
                    status: 403,
                );
            }

            abort(404);
        }

        return $next($request);
    }
}
