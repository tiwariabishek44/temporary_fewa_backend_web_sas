<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\SendOtpRequest;
use App\Http\Requests\Api\V1\Auth\VerifyOtpRequest;
use App\Models\User;
use App\Services\Auth\Exceptions\OtpException;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\OtpService;
use App\Services\Auth\OtpTargetResolver;
use App\Support\Api\ApiResponse;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;

/**
 * v1 OTP endpoints. The `verify` RESPONSE SHAPE IS FROZEN (shipped apps read the
 * flat `data.token`); the v2 equivalent returning an access+refresh pair lives at
 * /api/v2/auth/otp/verify. `otp/send` returns no token at all, so v2 reuses THIS
 * controller's send() verbatim rather than cloning it.
 */
class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly OtpTargetResolver $targetResolver,
    ) {}

    public function send(SendOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $purpose = $validated['purpose'] ?? 'login';
        $user = $this->resolveUser($validated);

        // Anti-enumeration (audit finding MEDIUM): the forgot-password surface
        // must never confirm whether an email/phone maps to an account. Respond
        // with a uniform generic success regardless of account existence/state;
        // only a real active account actually receives a code, and any
        // delivery/rate-limit error is swallowed (mirrors the web sendOtp flow).
        // The `login` purpose is deliberately left enumerable (unchanged) — the
        // app's login UX distinguishes "no such account" from "inactive".
        if ($purpose === 'forgot_password') {
            $result = null;

            if ($user && $user->is_active) {
                try {
                    $result = $this->otpService->send($user, $purpose);
                } catch (OtpException) {
                    // Swallowed on purpose: surfacing it would re-open the
                    // enumeration channel. OtpService still rate-limits sends
                    // internally.
                }
            }

            // Only tenant-wide, non-user-specific values are echoed (the TTL and
            // the tenant's configured channel), so in PRODUCTION the payload is
            // identical whether or not the account exists. dev_code is populated
            // only in local/testing (dev_bypass) and is null in production for
            // every case.
            return ApiResponse::success([
                'expires_in' => $result['expires_in'] ?? (int) config('otp.ttl_seconds', 300),
                'dev_bypass' => app()->environment(['local', 'testing']),
                'dev_code' => $result['dev_code'] ?? null,
                'channel' => $result['channel'] ?? Settings::otpChannel(),
            ]);
        }

        if (! $user) {
            return ApiResponse::error('INVALID_CREDENTIALS', __('Invalid credentials.'), status: 404);
        }

        if (! $user->is_active) {
            return ApiResponse::error('ACCOUNT_INACTIVE', __('Your account is inactive.'), status: 403);
        }

        try {
            $result = $this->otpService->send($user, $purpose);
        } catch (OtpException $exception) {
            $meta = [];

            if (! is_null($exception->retryAfter())) {
                $meta['retry_after'] = $exception->retryAfter();
            }

            return ApiResponse::error($exception->errorCode(), $exception->getMessage(), status: $exception->status(), meta: $meta);
        }

        return ApiResponse::success([
            'expires_in' => $result['expires_in'],
            'dev_bypass' => app()->environment(['local', 'testing']),
            'dev_code' => $result['dev_code'],
            'channel' => $result['channel'],
        ]);
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $this->resolveUser($validated);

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
            ],
        ]);
    }

    /**
     * Resolve the OTP target user from either the `phone` or `email` field.
     * Delegates to the shared OtpTargetResolver so /api/v2/auth/otp/verify
     * resolves the SAME account from the same payload.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveUser(array $validated): ?User
    {
        return $this->targetResolver->resolve($validated);
    }
}
