<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Models\User;
use App\Services\Auth\ApiCredentialAuthenticator;
use App\Services\Auth\Exceptions\CredentialException;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * v1 auth — the contract SHIPPED APPS depend on. Six live builds
 * (janauttahan, lak, namf, ncda, rolpali, sanakishan) parse the flat
 * `data.token` from this response, and NCDA/LAK are live in app stores.
 *
 * THIS RESPONSE SHAPE IS FROZEN. Do not add/remove/rename keys here and do not
 * shorten the token lifetime: an installed build cannot be updated retroactively.
 * The access+refresh token model lives at /api/v2/auth/* instead (additive), and
 * a v2 access token is an ordinary Sanctum bearer, so v2 clients keep calling
 * the existing /api/v1/* resource routes unchanged.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly ApiCredentialAuthenticator $credentials,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Credential rules live in ApiCredentialAuthenticator so v1 and v2 can
        // never drift apart. Error codes/messages/statuses are unchanged.
        try {
            $user = $this->credentials->authenticate(
                $request->loginIdentifier(),
                $validated['password'],
            );
        } catch (CredentialException $exception) {
            return ApiResponse::error($exception->errorCode(), $exception->getMessage(), status: $exception->status());
        }

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $this->loginActivityRecorder->recordApi($user, $request);

        $token = $user->createToken($validated['device_name'] ?? 'api')->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_member' => (bool) $user->is_member,
                'profile_completed' => ! is_null($user->profile_completed_at),
                'preferred_locale' => $user->preferred_locale,
                'user_type' => $user->userType(),
                'can_apply_for_membership' => $user->canApplyForMembership(),
            ],
        ]);
    }

    /**
     * Logout is VERSION-AGNOSTIC and serves both /api/v1/auth/logout and
     * /api/v2/auth/logout. It deletes the caller's current access token exactly
     * as before, and additionally revokes any refresh-token FAMILY that owns
     * that access token — resolved via refresh_tokens.access_token_id rather
     * than by assuming which version issued it. For a v1-issued token no family
     * exists, so the extra call is a no-op and v1 behaviour is unchanged.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($token = $user?->currentAccessToken()) {
            $tokenId = $token->getKey();

            // ORDER IS DELIBERATE. Deleting the caller's access token comes
            // FIRST and unconditionally: a logout must never leave a live bearer
            // behind, so it cannot be contingent on the (v2-only) family
            // revocation succeeding. Revoking first meant a database deadlock
            // inside revocation threw before this line ever ran — logout would
            // 500 AND the token would stay valid.
            $token->delete();

            // refresh_tokens.access_token_id is a plain column (no FK), so the
            // family is still resolvable after the token row is gone. Best-effort
            // by design: the caller IS already logged out, so a database failure
            // here must not turn a successful logout into a 500. The service logs
            // any failure on the security channel for alerting.
            $this->refreshTokens->revokeFamilyByAccessTokenIdBestEffort($tokenId, $user);
        }

        return ApiResponse::success([
            'revoked' => true,
        ]);
    }
}
