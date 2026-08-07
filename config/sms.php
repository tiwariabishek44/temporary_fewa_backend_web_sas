<?php

// Fewatech Teams SMS API configuration. Values here are the env fallbacks; the
// per-tenant token is overlaid at runtime from the encrypted tenant secret
// (`sms.fewatech.token`) by App\Providers\SmsConfigOverrideProvider, and the
// base URL / low-balance threshold from per-tenant AppSetting rows. Keep values
// static (no closures) so the merged config stays serializable for
// `php artisan config:cache`.
return [
    'fewatech' => [
        // Base URL for every endpoint (POST /send, GET /balance, POST /topups, ...).
        'base_url' => env('SMS_FEWATECH_BASE_URL', 'https://fewatech.com.np/teams/api/sms'),

        // Per-tenant bearer token (tsk_live_...). NEVER commit a real token.
        'token' => env('SMS_FEWATECH_TOKEN'),

        // Local low-balance threshold fallback used when the provider does not
        // return one on GET /balance.
        'low_balance_threshold' => (int) env('SMS_FEWATECH_LOW_BALANCE_THRESHOLD', 100),

        // Cache TTL (seconds) for the wallet balance shown in the header badge
        // and Integrations screen.
        'balance_cache_ttl' => (int) env('SMS_FEWATECH_BALANCE_CACHE_TTL', 300),

        // Short TTL (seconds) for the "unavailable" sentinel cached when a
        // balance fetch fails, so a down endpoint is not hit every render.
        'balance_error_cache_ttl' => (int) env('SMS_FEWATECH_BALANCE_ERROR_CACHE_TTL', 30),

        // HTTP client tuning + retry policy (retries apply ONLY to 5xx/timeout,
        // reusing the same Idempotency-Key so writes never double-charge).
        'connect_timeout' => (int) env('SMS_FEWATECH_CONNECT_TIMEOUT', 10),
        'timeout' => (int) env('SMS_FEWATECH_TIMEOUT', 30),
        'retry_times' => (int) env('SMS_FEWATECH_RETRY_TIMES', 3),
        'retry_sleep' => (int) env('SMS_FEWATECH_RETRY_SLEEP', 250),
    ],
];
