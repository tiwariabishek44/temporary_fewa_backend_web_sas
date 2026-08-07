<?php

namespace App\Support\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Models\User;

/**
 * Resolves the tenant's `ncda_business_directory.registration_eligibility`
 * setting — who may CREATE a business listing.
 *
 * Stored in `app_settings` keyed `ncda_business_directory` as
 * `value_json: {"registration_eligibility": "members"|"registered"|"both"}`.
 *
 * Three labels, two behaviours: `members` requires the `is_member` flag;
 * `registered` and `both` allow any authenticated user. The gate applies
 * to listing CREATION only — editing an existing listing is never blocked
 * by this resolver.
 *
 * Fork of App\Support\BusinessDirectory\RegistrationEligibilityResolver.
 */
final class RegistrationEligibilityResolver
{
    public const POLICY_MEMBERS = 'members';

    public const POLICY_REGISTERED = 'registered';

    public const POLICY_BOTH = 'both';

    public const DEFAULT_POLICY = self::POLICY_BOTH;

    /**
     * The stored policy value, defaulting to `both` (open) when unset or
     * when an unrecognised value is found.
     */
    public static function policy(): string
    {
        $row = AppSetting::query()->where('key', 'ncda_business_directory')->first();
        $value = (string) ($row?->value_json['registration_eligibility'] ?? self::DEFAULT_POLICY);

        return in_array($value, [self::POLICY_MEMBERS, self::POLICY_REGISTERED, self::POLICY_BOTH], true)
            ? $value
            : self::DEFAULT_POLICY;
    }

    /**
     * True when only members may create a listing.
     */
    public static function membersOnly(): bool
    {
        return self::policy() === self::POLICY_MEMBERS;
    }

    /**
     * Whether the given user may create a NEW business listing. Guests can
     * never register; under the members-only policy the user must carry the
     * `is_member` flag.
     */
    public static function userCanRegister(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (self::membersOnly()) {
            return (bool) $user->is_member;
        }

        return true;
    }

    /**
     * Machine-readable reason a user is blocked, or null when allowed.
     * A guest is reported as null — the gated surfaces are all auth-gated,
     * so reasonCode is only ever meaningfully called with a real user.
     */
    public static function reasonCode(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return self::userCanRegister($user) ? null : 'members_only';
    }
}
