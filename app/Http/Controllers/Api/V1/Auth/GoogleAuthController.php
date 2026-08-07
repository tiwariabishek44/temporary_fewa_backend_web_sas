<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\ApiTokenIssuer;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\LoginActivityRecorder;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleAuthService $googleAuthService,
        private readonly LoginActivityRecorder $loginRecorder,
        private readonly ApiTokenIssuer $tokenIssuer,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        $profile = $this->googleAuthService->verifyIdToken($request->input('id_token'));

        $user = $this->googleAuthService->findOrCreateUser($profile);

        if (! $user->is_active) {
            // BUGFIX (pre-existing): `403` was passed POSITIONALLY into
            // ApiResponse::error's 3rd parameter `array $details`, which is a
            // TypeError — an inactive Google account got a 500, never the
            // intended 403. Naming the argument restores the documented
            // behaviour. This is a bug fix, not a v1 contract change: the
            // endpoint could not previously return 403 at all.
            return ApiResponse::error('ACCOUNT_INACTIVE', __('auth.account_inactive'), status: 403);
        }

        $user->update(['last_login_at' => now()]);
        $this->loginRecorder->recordApi($user, $request);

        $tokens = $this->tokenIssuer->issuePair($user);

        return ApiResponse::success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_member' => (bool) $user->is_member,
                'profile_completed' => ! is_null($user->profile_completed_at),
                'preferred_locale' => $user->preferred_locale,
            ],
            'token' => $tokens['token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_type' => $tokens['token_type'],
        ], 200);
    }
}
