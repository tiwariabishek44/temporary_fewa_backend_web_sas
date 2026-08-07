<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Support\Tenancy\TenantSecretFile;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class PushNotifier
{
    /** @var array<string, array{token:string, expires_at:float}> Per-tenant access-token cache. */
    private static array $cachedAccessTokens = [];

    private const SHARED_KEY = '__shared__';

    public function send(Notification $notification, User $user, Collection $tokens): array
    {
        // Belt-and-suspenders for account removal: a removed user (inactive or
        // soft-deleted) must never receive push, even if a stale active token
        // survives. Push targets device tokens, not the phone number, so we do
        // NOT gate on phone here — legitimate Google/email users with no phone
        // must still get push. (SMS gates on the full User::canBeNotified().)
        if (! $user->is_active || $user->trashed()) {
            return [];
        }

        $tenant = tenant();
        if ($tenant !== null && ! $tenant->hasSecret('fcm.service_account_json')) {
            \Log::warning('PushNotifier: tenant has no FCM service account; skipping push.', [
                'tenant_id' => $tenant->id,
                'token_count' => $tokens->count(),
            ]);

            return [];
        }

        if ($tokens->isEmpty()) {
            throw new NotificationChannelException('No active device tokens for push delivery.');
        }

        $endpoint = $this->resolveEndpoint($tenant);
        $accessToken = $this->getAccessToken($tenant);

        $locale = $user->preferred_locale ?: app()->getLocale();
        $title = $notification->localizedTitle($locale) ?? $notification->title_en ?? $notification->title_ne ?? '';
        $body = $notification->localizedBody($locale) ?? '';

        // FCM data values must all be strings; flatten the structured metadata payload.
        $metadata = [];
        foreach ((array) ($notification->data ?? []) as $key => $value) {
            $metadata[(string) $key] = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value);
        }

        $results = [];

        foreach ($tokens as $token) {
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    // Title/body are duplicated into `data` so the Flutter
                    // background isolate (data-fallback path) and the
                    // foreground handler always have content even if the
                    // `notification` block is ever stripped/collapsed.
                    'data' => array_merge($metadata, [
                        'notification_id' => (string) $notification->id,
                        'type' => (string) $notification->type,
                        'link' => (string) $notification->link,
                        'channel_mask' => (string) $notification->channel_mask,
                        'title' => $title,
                        'body' => $body,
                    ]),
                    'android' => [
                        'priority' => 'high',
                        'notification' => [
                            'sound' => 'default',
                            'channel_id' => 'high_importance_channel',
                        ],
                    ],
                    // APNs: priority 10 = deliver immediately; required for
                    // reliable display when an iOS app is backgrounded/killed.
                    'apns' => [
                        'headers' => [
                            'apns-priority' => '10',
                        ],
                        'payload' => [
                            'aps' => [
                                'sound' => 'default',
                            ],
                        ],
                    ],
                ],
            ];

            // Partial-failure tolerance: a transport error (ConnectionException,
            // timeout, DNS, TLS) for ONE token must never abort the whole batch.
            // Record it and continue so the remaining tokens still get delivery.
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer '.$accessToken,
                    'Content-Type' => 'application/json',
                ])->timeout(10)->post($endpoint, $payload);
            } catch (\Throwable $e) {
                \Log::warning('PushNotifier: transport error for token; continuing batch.', [
                    'error' => $e->getMessage(),
                ]);
                $results[] = [
                    'token' => $token,
                    'success' => false,
                    'error' => $e->getMessage(),
                ];

                continue;
            }

            if ($response->failed()) {
                // Prune tokens FCM reports as permanently undeliverable so we
                // stop wasting sends (and quota) on them on the next fan-out.
                if ($this->isDeadTokenResponse($response)) {
                    $this->deactivateToken($token);
                }

                $results[] = [
                    'token' => $token,
                    'success' => false,
                    'error' => $response->body() ?: 'unknown error',
                ];
            } else {
                $results[] = [
                    'token' => $token,
                    'success' => true,
                    'response' => $response->json(),
                ];
            }
        }

        return $results;
    }

    /**
     * True when an FCM HTTP v1 error response indicates THIS token is
     * permanently undeliverable and should be deactivated (never retried).
     *
     * CRITICAL — must stay token-scoped. In a fan-out the payload is identical
     * for every token, so a REQUEST-level error (e.g. a bad/oversized `data`
     * value → 400 INVALID_ARGUMENT) fails for every token alike. Treating a
     * bare INVALID_ARGUMENT as "dead token" would deactivate the entire fleet
     * on a single payload regression (silent push death until users
     * re-register). Chat pushes carry user-controlled strings in `data`, so
     * this is reachable. Therefore:
     *   - UNREGISTERED (structured errorCode or raw-body fallback) → always dead
     *     (app uninstalled / token rotated).
     *   - INVALID_ARGUMENT → dead ONLY when a field violation names the token
     *     field (message.token); a request-level INVALID_ARGUMENT is ignored.
     *   - top-level NOT_FOUND (404) → dead (the registration was not found).
     */
    public function isDeadTokenResponse(\Illuminate\Http\Client\Response $response): bool
    {
        foreach ((array) $response->json('error.details', []) as $detail) {
            if (! is_array($detail)) {
                continue;
            }

            // UNREGISTERED = the token/installation is gone. Unconditionally dead.
            if (($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                return true;
            }

            // INVALID_ARGUMENT is dead ONLY when the violation is on the token
            // field itself — otherwise it's a request/payload error shared by
            // every token in the batch and must NOT prune anything.
            foreach ((array) ($detail['fieldViolations'] ?? []) as $violation) {
                $field = is_array($violation) ? (string) ($violation['field'] ?? '') : '';
                if ($field === 'message.token' || $field === 'token' || str_ends_with($field, '.token')) {
                    return true;
                }
            }
        }

        // A top-level NOT_FOUND is token-scoped (registration not found). We
        // deliberately do NOT prune on a bare top-level INVALID_ARGUMENT.
        if ((string) $response->json('error.status', '') === 'NOT_FOUND') {
            return true;
        }

        // Raw-body fallback for UNREGISTERED only (covers a structural change in
        // the details array). INVALID_ARGUMENT is intentionally excluded here.
        return str_contains((string) $response->body(), 'UNREGISTERED');
    }

    /**
     * Mark a device token inactive so it is excluded from future fan-outs.
     * Best-effort — a DB hiccup here must never break notification delivery.
     */
    public function deactivateToken(string $token): void
    {
        try {
            DeviceToken::query()->where('token', $token)->update(['is_active' => false]);
        } catch (\Throwable $e) {
            \Log::warning('PushNotifier: failed to deactivate dead token.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publish a single FCM HTTP v1 message to a TOPIC (fan-out to every device
     * subscribed to $topic) rather than to a per-device token. Reuses the same
     * per-tenant credential / endpoint / OAuth token as send(). Used by the
     * alerts fan-out (App\Services\Alerts\AlertDispatcher).
     *
     * @param  array<string, mixed>  $data  Structured metadata; values are stringified per FCM's data-map contract.
     * @return array{topic:string, success:bool, status?:int, error?:string}
     *
     * @throws NotificationChannelException When the FCM endpoint rejects the message.
     */
    public function sendAlertToTopic(
        string $topic,
        string $title,
        string $body,
        array $data = [],
        string $severity = '',
        int $vibrationMs = 0,
    ): array {
        // Mirror send(): a tenant without an FCM service account silently skips
        // rather than throwing when we try to mint an access token.
        $tenant = tenant();
        if ($tenant !== null && ! $tenant->hasSecret('fcm.service_account_json')) {
            \Log::warning('PushNotifier: tenant has no FCM service account; skipping topic push.', [
                'tenant_id' => $tenant->id,
                'topic' => $topic,
            ]);

            return ['topic' => $topic, 'success' => false, 'error' => 'no_fcm_service_account'];
        }

        $endpoint = $this->resolveEndpoint($tenant);
        $accessToken = $this->getAccessToken($tenant);

        // FCM data values must all be strings; flatten the structured payload
        // and fold in the alert delivery hints the Flutter client reads.
        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value);
        }
        if ($severity !== '') {
            $stringData['severity'] = $severity;
        }
        $stringData['vibration_ms'] = (string) $vibrationMs;
        $stringData += ['title' => $title, 'body' => $body];

        $payload = [
            'message' => [
                'topic' => $topic,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => $stringData,
                'android' => [
                    'priority' => 'high',
                    'notification' => [
                        'sound' => 'default',
                        'channel_id' => 'high_importance_channel',
                    ],
                ],
                'apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                    ],
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ],
                    ],
                ],
            ],
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$accessToken,
            'Content-Type' => 'application/json',
        ])->timeout(10)->post($endpoint, $payload);

        if ($response->failed()) {
            throw new NotificationChannelException(
                'FCM topic publish failed ('.$response->status().'): '.($response->body() ?: 'unknown error')
            );
        }

        return ['topic' => $topic, 'success' => true, 'status' => $response->status()];
    }

    public function tokensForUser(int $userId): Collection
    {
        return DeviceToken::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->pluck('token');
    }

    /**
     * Per-tenant FCM v1 endpoint, resolved from the active tenant context.
     * Shared transport for the in-app notification channel and the chat
     * fan-out (ChatPushNotifier) — never call without an active tenant in
     * tenant mode.
     */
    public function endpoint(): string
    {
        return $this->resolveEndpoint(tenant());
    }

    /**
     * HTTP headers for an FCM v1 POST built from the per-tenant access token.
     * Returns ['Authorization' => 'Bearer …', 'Content-Type' => 'application/json'].
     *
     * @return array<string, string>
     */
    public function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->getAccessToken(tenant()),
            'Content-Type' => 'application/json',
        ];
    }

    private function resolveEndpoint(?object $tenant): string
    {
        $projectId = $this->resolveProjectId($tenant);

        if ($projectId === '') {
            throw new NotificationChannelException('FCM project ID is not configured.');
        }

        return "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
    }

    private function resolveProjectId(?object $tenant): string
    {
        $value = $tenant?->getSecret('fcm.project_id');

        return (string) ($value ?? config('notifications.fcm.project_id'));
    }

    private function resolveServiceAccountPath(?object $tenant): string
    {
        if ($tenant !== null && $tenant->hasSecret('fcm.service_account_json')) {
            return TenantSecretFile::materialize('fcm.service_account_json');
        }

        // Fallback path is relative to storage/app/ (legacy behaviour preserved).
        return storage_path('app/'.config('notifications.fcm.service_account_path'));
    }

    private function getAccessToken(?object $tenant): string
    {
        $cacheKey = $tenant?->id ?? self::SHARED_KEY;
        $entry = self::$cachedAccessTokens[$cacheKey] ?? null;

        if ($entry !== null && microtime(true) < $entry['expires_at']) {
            return $entry['token'];
        }

        $serviceAccountPath = $this->resolveServiceAccountPath($tenant);

        if (! file_exists($serviceAccountPath)) {
            throw new NotificationChannelException(
                'FCM service account file not found: '.$serviceAccountPath
            );
        }

        $credentials = new ServiceAccountCredentials(
            'https://www.googleapis.com/auth/firebase.messaging',
            json_decode(file_get_contents($serviceAccountPath), true)
        );

        $token = $credentials->fetchAuthToken();

        if (empty($token['access_token'])) {
            throw new NotificationChannelException('Failed to obtain FCM OAuth2 access token.');
        }

        self::$cachedAccessTokens[$cacheKey] = [
            'token' => $token['access_token'],
            // Cache for 50 minutes (tokens are valid for ~60 minutes).
            'expires_at' => microtime(true) + 3000,
        ];

        return self::$cachedAccessTokens[$cacheKey]['token'];
    }
}
