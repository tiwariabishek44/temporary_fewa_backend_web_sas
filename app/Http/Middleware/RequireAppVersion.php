<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a parseable `X-App-Version` on every server-driven request, and makes
 * the version gate fail CLOSED.
 *
 * Before this, both SDUI controllers did:
 *
 *     $appVersion = (string) ($request->header('X-App-Version') ?? '999.0.0');
 *
 * The app has never sent that header, so the gate saw `999.0.0`, every floor
 * passed, and a widget declaring `min_app_version: 2.0.0` would ship happily to
 * a 1.0.4 build — which cannot render it, skips it to an invisible hole, and
 * emits no signal. That is precisely the failure the gate exists to prevent, and
 * it looked like success from both sides.
 *
 * There is one backend, so the server is always the newest thing in the system.
 * The only version skew that can exist is "old app, new server", which is what
 * `min_app_version` filtering solves — but only if we know how old the app is.
 * An unversioned request is a broken client, not a client to be served
 * everything.
 *
 * The parsed version is stashed on the request so controllers never re-read the
 * header (and so no controller can reintroduce a permissive default).
 */
class RequireAppVersion
{
    /** Request attribute the controllers read. */
    public const ATTRIBUTE = 'sdui.app_version';

    public function handle(Request $request, Closure $next): Response
    {
        $version = $request->header('X-App-Version');

        if (! is_string($version) || ! self::isSemver($version)) {
            return ApiResponse::error(
                'app_version_required',
                'A parseable X-App-Version header (e.g. 1.0.4) is required on server-driven endpoints.',
                [],
                400,
            );
        }

        $request->attributes->set(self::ATTRIBUTE, $version);

        return $next($request);
    }

    /** MAJOR.MINOR.PATCH, optionally with a pre-release / build suffix. */
    public static function isSemver(string $value): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $value);
    }
}
