<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Self-Service Signup
    |--------------------------------------------------------------------------
    |
    | Configuration for the public signup funnel introduced in Phase 5.
    | Some keys (verification_ttl_hours, public_enabled, etc.) are also
    | exposed via PlatformSetting and override these defaults at runtime.
    |
    */

    'public_enabled' => env('SIGNUP_PUBLIC_ENABLED', true),

    'verification_ttl_hours' => env('SIGNUP_VERIFICATION_TTL_HOURS', 24),

    'subdomain' => [
        'min_length' => 3,
        'max_length' => 40,
        // Words that may not be used as a tenant subdomain.
        // Includes infrastructure-style names and common impersonation risks.
        'blocklist' => [
            'www', 'api', 'admin', 'app', 'mail', 'email', 'smtp', 'imap', 'pop',
            'ftp', 'files', 'cdn', 'static', 'assets', 'media', 'images', 'img',
            'docs', 'help', 'support', 'status', 'blog', 'news',
            'login', 'auth', 'oauth', 'signup', 'signin', 'register',
            'dashboard', 'console', 'panel', 'superadmin', 'root',
            'fewa', 'fewaoms', 'oms', 'platform',
            'test', 'staging', 'dev', 'demo', 'sandbox',
            'me', 'we', 'you', 'us',
        ],
    ],

    'rate_limit' => [
        // Max signups per IP per day.
        'per_ip_per_day' => env('SIGNUP_RATE_LIMIT_PER_IP', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Single-use tenant login link
    |--------------------------------------------------------------------------
    |
    | After provisioning, the visitor is handed a signed URL on the tenant
    | subdomain that auto-logs the initial admin in once. The link is
    | short-lived to limit replay risk.
    |
    */
    'login_link_ttl_minutes' => env('SIGNUP_LOGIN_LINK_TTL_MINUTES', 30),
];
