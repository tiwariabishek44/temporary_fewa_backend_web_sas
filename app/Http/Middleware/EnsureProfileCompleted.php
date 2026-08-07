<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfileCompleted
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Settings::getBool('registration.profile_completion_required', true)) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user || ! is_null($user->profile_completed_at)) {
            return $next($request);
        }

        // API request — return JSON error
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::error(
                'PROFILE_INCOMPLETE',
                __('Please complete your profile before accessing this resource.'),
                403
            );
        }

        // Web request — redirect to profile completion
        return redirect()->route('profile.complete');
    }
}
