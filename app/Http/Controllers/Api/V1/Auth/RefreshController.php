<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\ApiTokenIssuer;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * `POST /api/v1/auth/refresh` — mint a new token pair from a refresh token.
 *
 * Behind `auth:sanctum`, but the presented token must carry the `refresh`
 * ability. An access token cannot reach this: that is the whole point, and it is
 * what makes a leaked access token harmless after its short life.
 *
 * **Rotation.** The refresh token that authorised this call is deleted and a
 * brand-new pair issued. A refresh token is therefore single-use: if one is
 * stolen and replayed, the legitimate device's next refresh fails and the user
 * is forced to re-login — theft surfaces instead of going unnoticed. The cost is
 * a rare edge (network dies after the server rotated but before the client
 * stored the new pair → that device re-logins), accepted for the security.
 */
class RefreshController extends Controller
{
    public function __invoke(Request $request, ApiTokenIssuer $issuer): JsonResponse
    {
        /** @var PersonalAccessToken|null $current */
        $current = $request->user()?->currentAccessToken();

        if ($current === null || ! $current->can(ApiTokenIssuer::REFRESH_ABILITY)) {
            return ApiResponse::error(
                'INVALID_REFRESH_TOKEN',
                __('This endpoint requires a refresh token.'),
                status: 403,
            );
        }

        $device = ApiTokenIssuer::deviceFromRefreshName((string) $current->name);

        // Rotate: the used refresh token dies now, before the new pair is minted.
        $current->delete();

        return ApiResponse::success($issuer->issuePair($request->user(), $device));
    }
}
