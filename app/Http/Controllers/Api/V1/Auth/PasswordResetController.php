<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\PasswordResetRequest;
use App\Models\User;
use App\Services\Auth\Exceptions\OtpException;
use App\Services\Auth\OtpService;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    public function reset(PasswordResetRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Anti-enumeration (audit finding LOW): verify the OTP BEFORE looking up
        // the account, so unknown and inactive emails funnel through the SAME
        // generic OTP error path instead of a dedicated 404 INVALID_CREDENTIALS /
        // 403 ACCOUNT_INACTIVE that directly confirmed the account. This removes
        // the explicit account-state signal — an email with no pending code
        // (unknown, inactive, or never-requested) all return OTP_EXPIRED. It is
        // NOT a constant-time / byte-identical guarantee across every state: a
        // real account WITH a pending code returns OTP_INVALID on a wrong guess,
        // which still differs from OTP_EXPIRED. Residual, accepted at LOW.
        try {
            $this->otpService->verifyForIdentifier($validated['email'], $validated['code'], 'forgot_password');
        } catch (OtpException $exception) {
            $meta = [];

            if (! is_null($exception->retryAfter())) {
                $meta['retry_after'] = $exception->retryAfter();
            }

            return ApiResponse::error($exception->errorCode(), $exception->getMessage(), status: $exception->status(), meta: $meta);
        }

        $user = User::query()->where('email', $validated['email'])->first();

        // Belt-and-suspenders: a valid OTP is only ever issued to a real active
        // account, so reaching here without one means the account vanished or
        // was deactivated between send and confirm. Fail with the same generic
        // OTP error rather than a distinct status that would leak account state.
        if (! $user || ! $user->is_active) {
            return ApiResponse::error('OTP_INVALID', __('The OTP code is invalid.'), status: 422);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Compromise-recovery (audit finding HIGH): revoke every existing Sanctum
        // personal access token so a token stolen with the old password cannot
        // survive the reset. The remember_token was already rotated above.
        $user->tokens()->delete();

        // Also revoke every refresh-token family so a stolen refresh token can't
        // mint a fresh access token after the reset (the tokens()->delete()
        // above only kills the live access tokens, not the refresh store).
        //
        // Best-effort: the new password and the token deletion are ALREADY
        // committed, so a database failure here must not 500 a reset that in
        // fact succeeded. Failures are logged on the security channel.
        $this->refreshTokens->revokeAllForUserBestEffort($user);

        return ApiResponse::success([
            'success' => true,
        ]);
    }
}
