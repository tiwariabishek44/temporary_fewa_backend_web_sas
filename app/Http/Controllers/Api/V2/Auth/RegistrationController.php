<?php

namespace App\Http\Controllers\Api\V2\Auth;

use App\Http\Controllers\Api\V2\Auth\Concerns\IssuesTokenPair;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SimpleRegisterRequest;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\RefreshTokenService;
use App\Services\Membership\RegistrationService;
use Illuminate\Http\JsonResponse;

/**
 * v2 registration — account creation is delegated to the SAME
 * RegistrationService (and the same SimpleRegisterRequest validation) that
 * /api/v1/auth/register uses; only the token envelope differs.
 */
class RegistrationController extends Controller
{
    use IssuesTokenPair;

    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly LoginActivityRecorder $loginRecorder,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function register(SimpleRegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $this->registrationService->createAccount(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            phone: $validated['phone'] ?? null,
        );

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
            'user_type' => $user->userType(),
            'can_apply_for_membership' => $user->canApplyForMembership(),
        ], status: 201);
    }
}
