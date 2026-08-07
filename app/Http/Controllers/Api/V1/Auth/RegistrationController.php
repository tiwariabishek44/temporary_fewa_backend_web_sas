<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SimpleRegisterRequest;
use App\Services\Auth\ApiTokenIssuer;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Membership\RegistrationService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class RegistrationController extends Controller
{
    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly LoginActivityRecorder $loginRecorder,
        private readonly ApiTokenIssuer $tokenIssuer,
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
                'user_type' => $user->userType(),
                'can_apply_for_membership' => $user->canApplyForMembership(),
            ],
            'token' => $tokens['token'],
            'refresh_token' => $tokens['refresh_token'],
            'token_type' => $tokens['token_type'],
        ], status: 201);
    }
}
