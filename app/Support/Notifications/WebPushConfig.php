<?php

namespace App\Support\Notifications;

/**
 * Resolves the browser web-push (FCM JS SDK) CLIENT configuration for the
 * active tenant. Per-tenant secrets ("fcm.web.*" + the shared "fcm.project_id")
 * take precedence over the config/env fallback, mirroring how PushNotifier
 * resolves the server-side service account.
 *
 * This is client config only — it carries NO service-account credentials, so it
 * is safe to embed in a page for the firebase-js SDK. The server push send
 * still authenticates with the per-tenant service account inside PushNotifier;
 * web-push reuses that exact send path (web tokens are stored alongside mobile
 * tokens in device_tokens), so FCM auth is never duplicated.
 *
 * When the config is incomplete (no api_key / app_id / vapid_key) isConfigured()
 * returns false; the opt-in UI then hides itself and the JS init is a no-op, so
 * an unconfigured tenant degrades gracefully with no errors.
 */
class WebPushConfig
{
    /**
     * The Firebase web app config consumed by `initializeApp()`, plus the
     * VAPID public key used by `getToken({ vapidKey })`.
     *
     * @return array{
     *     apiKey:string,
     *     authDomain:string,
     *     projectId:string,
     *     messagingSenderId:string,
     *     appId:string,
     *     vapidKey:string
     * }
     */
    public static function forCurrentTenant(): array
    {
        $tenant = function_exists('tenant') ? tenant() : null;

        $secret = static fn (string $key): ?string => $tenant?->getSecret($key);

        $projectId = $secret('fcm.project_id')
            ?: (string) config('notifications.fcm.project_id', '');

        $apiKey = $secret('fcm.web.api_key')
            ?: (string) config('notifications.fcm.web.api_key', '');

        $authDomain = $secret('fcm.web.auth_domain')
            ?: (string) config('notifications.fcm.web.auth_domain', '')
            ?: ($projectId !== '' ? $projectId.'.firebaseapp.com' : '');

        $senderId = $secret('fcm.web.messaging_sender_id')
            ?: (string) config('notifications.fcm.web.messaging_sender_id', '');

        $appId = $secret('fcm.web.app_id')
            ?: (string) config('notifications.fcm.web.app_id', '');

        $vapidKey = $secret('fcm.web.vapid_key')
            ?: (string) config('notifications.fcm.web.vapid_key', '');

        return [
            'apiKey' => $apiKey,
            'authDomain' => $authDomain,
            'projectId' => $projectId,
            'messagingSenderId' => $senderId,
            'appId' => $appId,
            'vapidKey' => $vapidKey,
        ];
    }

    /**
     * Whether enough web config exists to actually request a web push token.
     * Requires the three values the FCM web flow cannot work without:
     * apiKey + appId (initializeApp) and the VAPID key (getToken).
     */
    public static function isConfigured(): bool
    {
        $cfg = self::forCurrentTenant();

        return $cfg['apiKey'] !== ''
            && $cfg['appId'] !== ''
            && $cfg['projectId'] !== ''
            && $cfg['messagingSenderId'] !== ''
            && $cfg['vapidKey'] !== '';
    }
}
