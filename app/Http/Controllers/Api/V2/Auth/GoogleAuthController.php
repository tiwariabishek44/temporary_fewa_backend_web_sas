<?php

namespace App\Http\Controllers\Api\V2\Auth;

use App\Http\Controllers\Api\V2\Auth\Concerns\IssuesTokenPair;
use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * v2 Google sign-in — token verification and user resolution are delegated to
 * the SAME GoogleAuthService that /api/v1/auth/google uses; only the token
 * envelope differs.
 */
class GoogleAuthController extends Controller
{
    use IssuesTokenPair;

    public function __construct(
        private readonly GoogleAuthService $googleAuthService,
        private readonly LoginActivityRecorder $loginRecorder,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        $profile = $this->googleAuthService->verifyIdToken($request->input('id_token'));

        $user = $this->googleAuthService->findOrCreateUser($profile);

        if (! $user->is_active) {
            // `status:` is NAMED on purpose — ApiResponse::error's 3rd positional
            // parameter is `array $details`, so passing 403 there is a TypeError
            // and the caller gets a 500 instead of the intended 403.
            return ApiResponse::error('ACCOUNT_INACTIVE', __('auth.account_inactive'), status: 403);
        }

        $user->update(['last_login_at' => now()]);
        $this->loginRecorder->recordApi($user, $request);

        $tokens = $this->refreshTokens->issue($user, $request);

        return $this->tokenPairResponse($tokens, [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_member' => (bool) $user->is_member,
            'profile_completed' => ! is_null($user->profile_completed_at),
            'preferred_locale' => $user->preferred_locale,
        ]);
    }
}
