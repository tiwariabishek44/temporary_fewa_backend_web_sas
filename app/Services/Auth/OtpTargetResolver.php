<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * THE single source of truth for resolving the OTP target user from a validated
 * request payload. Shared by /api/v1/auth/otp/* and /api/v2/auth/otp/verify so
 * the two versions cannot drift on WHICH account an OTP applies to.
 *
 * Phone takes precedence when supplied (phone-mode flows); otherwise the legacy
 * email lookup applies. OtpService keys off the returned $user object, so
 * delivery channel + code storage keep working unchanged either way.
 *
 * Extracted verbatim from Api\V1\Auth\OtpController::resolveUser() — behaviour
 * is unchanged, proven by the unmodified v1 OtpApiTest.
 */
class OtpTargetResolver
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function resolve(array $validated): ?User
    {
        $phone = isset($validated['phone']) ? trim((string) $validated['phone']) : '';

        if ($phone !== '') {
            return User::query()->where('phone', $phone)->first();
        }

        $email = isset($validated['email']) ? trim((string) $validated['email']) : '';

        if ($email !== '') {
            return User::query()->where('email', $email)->first();
        }

        return null;
    }
}
