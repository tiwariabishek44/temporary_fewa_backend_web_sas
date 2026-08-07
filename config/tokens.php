<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Access token lifetime (v2 only)
    |--------------------------------------------------------------------------
    |
    | Minutes a /api/v2/auth/* access token stays valid before the client must
    | rotate it via POST /api/v2/auth/refresh.
    |
    | This is applied as an EXPLICIT per-token `expires_at` at mint time — it is
    | deliberately NOT config/sanctum.php's global `expiration`. Sanctum's guard
    | ANDs the global cap with the per-token expiry (see
    | Laravel\Sanctum\Guard::isValidAccessToken), so a per-token value can only
    | ever SHORTEN a token, never extend it. Lowering the global knob would
    | therefore also cap every v1 token — logging out the six SHIPPED apps that
    | still rely on v1's long-lived token. The global default stays untouched.
    |
    */

    'access_ttl_minutes' => (int) env('ACCESS_TOKEN_TTL_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Refresh token lifetimes (v2 only)
    |--------------------------------------------------------------------------
    |
    | The v2 API pairs the short-lived access token above with a long-lived
    | rotating refresh token. These three knobs govern the refresh token half:
    |
    |   refresh_ttl_days         Sliding lifetime of a single refresh token. Each
    |                            rotation mints a fresh token valid for this many
    |                            days from the moment it is issued.
    |   refresh_family_ttl_days  Absolute cap on a token FAMILY (a login and all
    |                            of its rotations). Copied unchanged into every
    |                            descendant, so the family dies this many days
    |                            after the original login no matter how often it
    |                            rotated — forcing a full re-login.
    |   refresh_grace_seconds    Window after a token is consumed during which a
    |                            replay of that same token returns the identical
    |                            already-minted pair (idempotent retry) instead of
    |                            being treated as theft. Absorbs offline/flaky-
    |                            network double-submits without a false reuse alarm.
    |
    */

    'refresh_ttl_days' => (int) env('REFRESH_TOKEN_TTL_DAYS', 30),

    'refresh_family_ttl_days' => (int) env('REFRESH_TOKEN_FAMILY_TTL_DAYS', 90),

    'refresh_grace_seconds' => (int) env('REFRESH_TOKEN_GRACE_SECONDS', 60),

];
