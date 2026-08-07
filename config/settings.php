<?php

return [
    'cache_ttl' => env('SETTINGS_CACHE_TTL', 300),

    'defaults' => [
        'org' => [
            'name_en' => 'Fewa Organization Management System',
            'name_ne' => 'फेवा संगठन व्यवस्थापन प्रणाली',
            'phone' => '+9779705834173',
            'phone_primary' => '+9779705834173',
            'phone_secondary' => null,
            'email' => 'info@fewatech.com.np',
            'address_en' => 'New Baneshwor, Kathmandu',
            'address_ne' => 'नयाँ बानेश्वर, काठमाडौं',
            'social' => [
                'facebook' => null,
                'instagram' => null,
                'youtube' => null,
                'x' => null,
                'tiktok' => null,
            ],
            'signature' => [
                'chief_secretary_path' => null,
                'president_path' => null,
            ],
        ],
        'i18n' => [
            'default_locale' => 'en',
            'default_locale_web' => 'en',
            'default_locale_app' => 'en',
            'supported_locales' => ['en', 'ne'],
        ],
        'renewal' => [
            'invoice_days_before' => 30,
            'reminder_days' => [14, 3, 0],
            'grace_days' => 7,
            'auto_invoice_on_registration' => false,
            // Fixed renewal-date anchor policy. When set to anything other than
            // 'rolling', every new term/renewal created after this ships lands on a
            // shared calendar anchor instead of the member's own anniversary. See
            // App\Support\Calendar\RenewalAnchor.
            //   rolling      → per-member anniversary (default / legacy behaviour)
            //   ashadh_end   → last day of Ashadh/Aasar (BS month 3), per BS year
            //   bs_new_year  → Baishakh 1 (BS New Year)
            //   ad_new_year  → January 1 (AD New Year)
            //   fixed_date   → a recurring admin-entered AD month/day (below)
            'anchor_policy' => 'rolling',
            // Recurring AD month (1-12) and day (1-31) used only by the fixed_date
            // policy. Null when another policy is active.
            'anchor_month' => null,
            'anchor_day' => null,
        ],
        'features' => [
            'enable_push' => true,
            'enable_sms' => false,
            'dashboard' => [
                'show_notices' => true,
                'show_news' => true,
                'show_prices' => true,
                'show_media' => true,
                'show_downloads' => true,
                'show_notifications' => true,
                'show_events' => true,
            ],
        ],
        'modules' => [
            'cms_pages' => true,
            'app_slider' => true,
            'media_gallery' => true,
            'board_members' => true,
            'founding_members' => true,
            'bulk_sms' => true,
            'certificates' => true,
            'gps_tracking' => false,
            'admin_todos' => true,
            'admin_notes' => true,
            'chats' => false,
            'events' => true,
            'fund_raiser' => false,
            'id_cards' => false,
            'downloads' => true,
        ],
        'membership' => [
            'require_location' => false,
            'has_types' => true,
            'requires_payment' => true,
            'requires_approval' => true,
            'grace_period_days' => 7,
            'payment_methods' => ['manual_slip'],
            'default_type_id' => null,
            'allow_reapply' => true,
            'require_documents' => true,

            // Country-driven permanent + temporary address capture (App\Support\
            // Address\AddressConfig). `enabled => false` is the isolation
            // contract: absent config ⇒ byte-identical current behaviour for
            // every tenant. A tenant opts in by writing rows into ITS OWN
            // app_settings table — there is no tenant allowlist, no sector gate
            // and no hardcoded slug anywhere in the feature.
            //
            // `membership_type_ids => []` means EVERY membership type. Rolpali
            // lists only नयाँ दर्ता (New Registration) under `permanent`, because
            // a renewing member's permanent address is already on file and must
            // not be asked for again.
            'address' => [
                'enabled' => false,
                'permanent' => [
                    'enabled' => true,
                    'required' => true,
                    'default_country' => 'NP',
                    'membership_type_ids' => [],
                ],
                'temporary' => [
                    'enabled' => true,
                    'required' => false,
                    'default_country' => null,   // force an explicit pick
                    'membership_type_ids' => [],
                ],
            ],

            // Copy an admin-created member's uploaded applicant photo (a
            // `file` registration field flagged options.maps_to=profile_photo)
            // onto Member::profile_photo_file_id, mirroring the public
            // applicant path's unconditional copy-once-if-empty step. OFF by
            // default — every tenant keeps today's behaviour (no copy on
            // admin-create) until a superadmin opts in. Rolpali ships ON via
            // a tenant data migration — see App\Support\Membership\
            // AdminPhotoCopySetting.
            'photo' => [
                'copy_applicant_photo_on_admin_create' => false,
            ],
        ],
        'billing' => [
            'invoice_auto_due_days' => 7,
        ],
        'media' => [
            'profile_default_path' => 'placeholders/samle-profile-picture.jpeg',
        ],
        'guest' => [
            'allow_browsing' => false,
            'access' => [
                'news' => true,
                'notices' => true,
                'events' => true,
                'press_releases' => true,
                'board_members' => true,
                'founding_members' => true,
                'media_gallery' => true,
                'downloads' => true,
                'fund_raiser' => true,
                'members_directory' => false,
                'about' => true,
                'contact' => true,
                'terms' => true,
                'privacy' => true,
                'vision' => true,
            ],
        ],
        'legal' => [
            'privacy_url' => '#',
            'terms_url' => '#',
        ],
        'auth' => [
            'otp_channel' => 'email',
            // Allow users to sign in with their phone number (in addition to
            // email) + password on the mobile API and web member login.
            // Defaults ON; a tenant may disable it to force email-only login.
            'allow_phone_login' => true,
            // Per-tenant login-mode hint surfaced to the mobile app via
            // GET /api/v1/meta/config. Drives ONLY the app UI — the backend
            // login endpoint stays permissive (phone OR email) regardless of
            // this value, so no user is ever locked out. One of:
            //   email_password | phone_password | phone_otp
            'login_mode' => 'phone_password',
        ],
        'removal' => [
            // Master switch for both public removal pages + both footer links.
            'requests_enabled' => true,
            // Per-page toggles (also require the master switch above).
            'account_enabled' => true,
            'data_enabled' => true,
            // Extra address emailed on a new request (in addition to the
            // in-app admin notification). Null = no extra email.
            'notify_email' => null,
        ],
    ],
];
