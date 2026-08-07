<?php

namespace App\Http\Controllers\Api\V2\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\Exceptions\RefreshTokenException;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v2/auth/refresh — exchange a refresh token for a fresh
 * access+refresh pair.
 *
 * v2 ONLY: v1 issues no refresh tokens, so there is nothing for a v1 client to
 * rotate. Intentionally NOT behind auth:sanctum — the access token has already
 * expired by the time a client calls this, so the refresh token itself (in the
 * BODY, never a Bearer header) is the sole credential.
 */
class RefreshController extends Controller
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'refresh_token' => ['required', 'string'],
        ]);

        try {
            $payload = $this->refreshTokens->rotate($validated['refresh_token'], $request);
        } catch (RefreshTokenException $exception) {
            return ApiResponse::error($exception->errorCode(), $exception->getMessage(), status: $exception->status());
        }

        return ApiResponse::success($payload);
    }
}
