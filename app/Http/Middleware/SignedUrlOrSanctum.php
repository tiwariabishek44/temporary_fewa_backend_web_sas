<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows the request through if EITHER the URL signature is valid OR a
 * Sanctum bearer token resolves to an authenticated user.
 *
 * Use for private-file routes that serve both signed-link consumers
 * (admin previews, time-limited email links) and authenticated mobile
 * clients whose cached image URLs may outlive the 15-minute signature.
 *
 * When a bearer token authenticates the user, the resolved user is also
 * pushed into the `web` guard so downstream controllers that read
 * Auth::guard('web')->user() (the existing pattern) work without change.
 */
class SignedUrlOrSanctum
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature()) {
            return $next($request);
        }

        if ($request->bearerToken() !== null) {
            $user = Auth::guard('sanctum')->user();

            if ($user !== null) {
                Auth::guard('web')->setUser($user);

                return $next($request);
            }
        }

        abort(403, 'Unauthorized download.');
    }
}
