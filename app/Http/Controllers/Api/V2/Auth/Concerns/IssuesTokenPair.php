<?php

namespace App\Http\Controllers\Api\V2\Auth\Concerns;

use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Renders the v2 auth envelope: an access+refresh token pair plus the user
 * block. One place so every v2 issuer (login, register, google, otp/verify)
 * emits an identical shape.
 */
trait IssuesTokenPair
{
    /**
     * @param  array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}  $tokens
     * @param  array<string, mixed>  $user
     */
    private function tokenPairResponse(array $tokens, array $user, int $status = 200): JsonResponse
    {
        return ApiResponse::success([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_type' => $tokens['token_type'],
            'expires_in' => $tokens['expires_in'],
            'refresh_expires_in' => $tokens['refresh_expires_in'],
            'user' => $user,
        ], status: $status);
    }
}
