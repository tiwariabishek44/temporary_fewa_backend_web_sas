<?php

namespace App\Support\Visibility;

use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;

class AudienceScope
{
    public const REGISTERED   = 'registered';   // any authenticated User
    public const MEMBERS_ONLY = 'members_only'; // User with active, non-suspended Member row

    public static function get(string $featureKey): string
    {
        return Settings::get($featureKey . '.audience_scope', self::REGISTERED);
    }

    public static function userCanSee(?User $user, string $featureKey): bool
    {
        if (! $user) {
            return false;
        }

        if (self::get($featureKey) === self::REGISTERED) {
            return true;
        }

        // members_only: must have an active, non-suspended Member row
        $member = $user->member;

        return $member !== null
            && (bool) $member->is_active
            && $member->suspended_at === null;
    }

    public static function applyToQuery(Builder $q, string $featureKey, ?User $user): Builder
    {
        return self::userCanSee($user, $featureKey)
            ? $q
            : $q->whereRaw('1 = 0');
    }
}
