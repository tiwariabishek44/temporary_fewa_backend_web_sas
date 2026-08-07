<?php

// FCM credentials are resolved per-tenant inside PushNotifier — tenant secrets
// take precedence over the env fallbacks below. Values here MUST stay static
// (no closures) so the merged config remains serializable for
// `php artisan config:cache`. See app/Services/Notifications/PushNotifier.php.
return [
    'fcm' => [
        'service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH', 'firebase/service-account.json'),
        'project_id' => env('FCM_PROJECT_ID', 'fewaoms'),

        // Browser web-push (FCM JS SDK) client config. The SERVER push send
        // reuses the service account above (never duplicated). These are the
        // *client* values the firebase-js SDK needs to obtain a web token, and
        // the VAPID public key for getToken(). Per-tenant overrides are
        // resolved first via tenant secrets ("fcm.web.*"); these env values are
        // the shared fallback. All optional — when api_key/app_id/vapid_key are
        // empty the opt-in UI hides itself and registration is a no-op, so an
        // unconfigured tenant degrades gracefully (no errors). See
        // App\Support\Notifications\WebPushConfig.
        'web' => [
            'api_key' => env('FCM_WEB_API_KEY', ''),
            'auth_domain' => env('FCM_WEB_AUTH_DOMAIN', ''),
            'messaging_sender_id' => env('FCM_WEB_MESSAGING_SENDER_ID', ''),
            'app_id' => env('FCM_WEB_APP_ID', ''),
            'vapid_key' => env('FCM_WEB_VAPID_KEY', ''),
        ],
    ],
    'sms' => ['enabled' => env('SMS_NOTIFICATIONS_ENABLED', false)],
    'email' => ['enabled' => env('EMAIL_NOTIFICATIONS_ENABLED', true)],
    'chat' => [
        // When true, is_all_members chats fan out via a single FCM topic
        // ("chat_<id>") instead of per-token sends. Flip to false to revert
        // to per-recipient HTTP calls for backout.
        'use_topics_for_all_members' => filter_var(
            env('FCM_CHAT_USE_TOPICS_FOR_ALL_MEMBERS', true),
            FILTER_VALIDATE_BOOLEAN
        ),

        // Maximum body length carried in the FCM data payload (mb-aware char count).
        // Stays well under FCM's 4 KB total payload cap once metadata is added.
        'body_preview_chars' => (int) env('FCM_CHAT_BODY_PREVIEW_CHARS', 200),
    ],
];
