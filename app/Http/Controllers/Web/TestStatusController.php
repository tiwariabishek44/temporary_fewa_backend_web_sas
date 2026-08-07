<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class TestStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Version/environment/server disclosure is only for authenticated
        // superadmins. Mirrors App\Http\Middleware\EnsureSuperadmin's identity
        // check; unauthenticated callers get a plain 404 (route gated here
        // rather than in the route file, which another batch owns).
        abort_unless(auth('superadmin')->check(), 404);

        return response()->json([
            'status' => 'success',
            'application' => 'FewaOMS',
            'environment' => app()->environment(),
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'server_software' => Str::of(request()->server('SERVER_SOFTWARE'))->trim()->whenEmpty(fn () => null),
        ]);
    }
}
