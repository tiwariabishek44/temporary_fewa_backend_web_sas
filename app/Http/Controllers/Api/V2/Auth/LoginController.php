<?php

namespace App\Http\Controllers\Api\V2\Auth;

use App\Http\Controllers\Api\V2\Auth\Concerns\IssuesTokenPair;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Services\Auth\ApiCredentialAuthenticator;
use App\Services\Auth\Exceptions\CredentialException;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * v2 login — same credentials, new envelope.
 *
 * Credential verification is NOT reimplemented here: it runs through the shared
 * ApiCredentialAuthenticator that /api/v1/auth/login also uses, so the two
 * versions can never diverge on who may sign in. Only the response differs — v2
 * returns a SHORT-LIVED access token plus a rotating refresh token instead of
 * v1's single long-lived flat `token`.
 *
 * The request contract is deliberately the v1 LoginRequest: identifier/email +
 * password + optional device_name is unchanged, so there is nothing to fork.
 */
class LoginController extends Controller
{
    use IssuesTokenPair;

    public function __construct(
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly ApiCredentialAuthenticator $credentials,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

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

        $tokens = $this->refreshTokens->issue($user, $request);

        return $this->tokenPairResponse($tokens, [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_member' => (bool) $user->is_member,
            'profile_completed' => ! is_null($user->profile_completed_at),
            'preferred_locale' => $user->preferred_locale,
            'user_type' => $user->userType(),
            'can_apply_for_membership' => $user->canApplyForMembership(),
        ]);
    }
}
