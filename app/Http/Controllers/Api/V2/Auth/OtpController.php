<?php

namespace App\Http\Controllers\Api\V2\Auth;

use App\Http\Controllers\Api\V2\Auth\Concerns\IssuesTokenPair;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\VerifyOtpRequest;
use App\Services\Auth\Exceptions\OtpException;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\OtpService;
use App\Services\Auth\OtpTargetResolver;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * v2 OTP verification — code checking is delegated to the SAME OtpService and
 * the target account to the SAME OtpTargetResolver that /api/v1/auth/otp/verify
 * uses; only the token envelope differs.
 *
 * There is deliberately NO v2 `otp/send`: that endpoint issues no token, so its
 * v1 response is already correct for v2 and the v2 route points straight at the
 * v1 controller rather than cloning it.
 */
class OtpController extends Controller
{
    use IssuesTokenPair;

    public function __construct(
        private readonly OtpService $otpService,
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly OtpTargetResolver $targetResolver,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $this->targetResolver->resolve($validated);

        if (! $user) {
            return ApiResponse::error('INVALID_CREDENTIALS', __('Invalid credentials.'), status: 404);
        }

        if (! $user->is_active) {
            return ApiResponse::error('ACCOUNT_INACTIVE', __('Your account is inactive.'), status: 403);
        }

        try {
            $this->otpService->verify($user, $validated['code']);
        } catch (OtpException $exception) {
            $meta = [];

            if (! is_null($exception->retryAfter())) {
                $meta['retry_after'] = $exception->retryAfter();
            }

            return ApiResponse::error($exception->errorCode(), $exception->getMessage(), status: $exception->status(), meta: $meta);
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
        ]);
    }
}
