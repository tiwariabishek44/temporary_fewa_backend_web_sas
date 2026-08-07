<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;

/**
 * Resolves a single login identifier — either an email address or a phone
 * number — to the matching {@see User}. Pure lookup: no password verification
 * and no side effects, so both the API and web login controllers can share the
 * exact same auto-detection logic.
 *
 * Email vs. phone is auto-detected from the input. Phone resolution is gated by
 * the per-tenant `auth.allow_phone_login` setting (defaults ON) so a tenant can
 * disable phone login without affecting email login.
 */
class LoginIdentifierResolver
{
    /**
     * Resolve the given raw identifier to a user, or null if none matches.
     *
     * Never throws for malformed input — an unparseable phone or an unknown
     * identifier simply returns null so callers surface a generic
     * "invalid credentials" failure without leaking which field was wrong.
     */
    public function resolve(string $identifier): ?User
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        // An input that parses as an email is always treated as an email,
        // regardless of the phone-login setting. Email comparison is
        // case-insensitive (MySQL CI collation + explicit lower-casing).
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false) {
            return User::query()
                ->where('email', Str::lower($identifier))
                ->first();
        }

        // Not an email — only attempt a phone lookup when phone login is on.
        if (! $this->phoneLoginEnabled()) {
            return null;
        }

        // Normalise to the stored 10-digit form. Non-phone junk (wrong length)
        // resolves to null rather than throwing.
        if (! PhoneNumber::isTenDigits($identifier)) {
            return null;
        }

        $tenDigits = PhoneNumber::digits($identifier);

        return User::query()
            ->where('phone', $tenDigits)
            ->first();
    }

    /**
     * Whether phone-number login is enabled for the current tenant.
     * Defaults ON; a tenant may disable it via `auth.allow_phone_login`.
     */
    public function phoneLoginEnabled(): bool
    {
        return (bool) Settings::getBool('auth.allow_phone_login', true);
    }
}
