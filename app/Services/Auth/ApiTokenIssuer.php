<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Issues the mobile API token *pair*: a short-lived access token and a
 * long-lived refresh token.
 *
 * Why two tokens. The access token rides on every one of ~260 requests, so its
 * exposure surface is large (proxies, logs, interception) — it must die quickly.
 * The refresh token is sent to exactly one endpoint (`/auth/refresh`), so it can
 * live long. The tokens are distinguished by Sanctum **abilities**, not just
 * lifetime:
 *
 *   - access token  → ability `access`  → works on the normal API, cannot refresh
 *   - refresh token → ability `refresh` → can ONLY mint a new pair
 *
 * The critical property this buys: a **leaked access token cannot refresh
 * itself.** It expires in [access_token_ttl] and is gone. Before this, the app
 * had a single 7-day token and no refresh at all, so every user was silently
 * 401'd after 7 days.
 *
 * Expiry is per-token (`expires_at` column), so `config('sanctum.expiration')`
 * is null — a global expiration would otherwise cap the refresh token at the
 * access token's lifetime.
 */
class ApiTokenIssuer
{
    /** Sanctum ability marking a normal, everyday access token. */
    public const ACCESS_ABILITY = 'access';

    /** Sanctum ability marking a refresh token — it can do nothing else. */
    public const REFRESH_ABILITY = 'refresh';

    /**
     * Mint a fresh access + refresh pair for [user] on [device].
     *
     * @return array{token: string, refresh_token: string, token_type: string}
     */
    public function issuePair(User $user, ?string $device = null): array
    {
        $device = $device !== null && $device !== '' ? $device : 'api';

        $accessTtl = (int) config('sanctum.access_token_ttl');
        $refreshTtl = (int) config('sanctum.refresh_token_ttl');

        $access = $user->createToken(
            $device,
            [self::ACCESS_ABILITY],
            now()->addMinutes($accessTtl),
        );

        $refresh = $user->createToken(
            self::refreshTokenName($device),
            [self::REFRESH_ABILITY],
            now()->addMinutes($refreshTtl),
        );

        return [
            'token' => $access->plainTextToken,
            'refresh_token' => $refresh->plainTextToken,
            'token_type' => 'Bearer',
        ];
    }

    /** The DB label for a device's refresh token, so it reads clearly in the tokens table. */
    public static function refreshTokenName(string $device): string
    {
        return $device.' (refresh)';
    }

    /** The device name a refresh token was minted for, recovering it from the label. */
    public static function deviceFromRefreshName(string $name): string
    {
        return str_replace(' (refresh)', '', $name);
    }
}
