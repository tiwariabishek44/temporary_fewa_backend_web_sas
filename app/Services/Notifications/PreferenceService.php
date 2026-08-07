<?php

namespace App\Services\Notifications;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Settings\Settings;

class PreferenceService
{
    /**
     * @return array<int, array{channel:string,topic:?string,enabled:bool}>
     */
    public function list(User $user): array
    {
        $defaults = $this->defaultPreferences();

        $overrides = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->get()
            ->map(fn (NotificationPreference $preference) => [
                'channel' => $preference->channel,
                'topic' => $preference->topic,
                'enabled' => (bool) $preference->enabled,
            ]);

        $combined = $defaults;

        foreach ($overrides as $override) {
            $key = $this->preferenceKey($override['channel'], $override['topic']);
            $combined[$key] = $override;
        }

        return array_values($combined);
    }

    /**
     * @param  array<int, array{channel:string,topic:?string,enabled:bool}>  $payload
     * @return array<int, array{channel:string,topic:?string,enabled:bool}>
     */
    public function update(User $user, array $payload): array
    {
        $allowedChannels = ['in_app', 'push', 'sms', 'email'];

        $records = [];

        foreach ($payload as $entry) {
            $channel = $entry['channel'] ?? null;

            if (! $channel || ! in_array($channel, $allowedChannels, true)) {
                continue;
            }

            $topic = isset($entry['topic']) ? (string) $entry['topic'] : null;
            $enabled = (bool) ($entry['enabled'] ?? true);

            $records[] = [
                'channel' => $channel,
                'topic' => $topic,
                'enabled' => $enabled,
            ];
        }

        NotificationPreference::query()->where('user_id', $user->id)->delete();

        $now = now();
        $insert = collect($records)->map(fn ($record) => [
            'user_id' => $user->id,
            'channel' => $record['channel'],
            'topic' => $record['topic'],
            'enabled' => $record['enabled'],
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if (! empty($insert)) {
            NotificationPreference::query()->insert($insert);
        }

        return $this->list($user);
    }

    /**
     * @return array<string, array{channel:string,topic:?string,enabled:bool}>
     */
    private function defaultPreferences(): array
    {
        $pushEnabled = Settings::getBool('features.enable_push', true) ?? true;
        $smsEnabled = Settings::getBool('features.enable_sms', false) ?? false;

        $defaults = [
            $this->preferenceKey('in_app', null) => [
                'channel' => 'in_app',
                'topic' => null,
                'enabled' => true,
            ],
            $this->preferenceKey('push', null) => [
                'channel' => 'push',
                'topic' => null,
                'enabled' => $pushEnabled,
            ],
            $this->preferenceKey('sms', null) => [
                'channel' => 'sms',
                'topic' => null,
                'enabled' => $smsEnabled,
            ],
            $this->preferenceKey('email', null) => [
                'channel' => 'email',
                'topic' => null,
                'enabled' => true,
            ],
        ];

        return $defaults;
    }

    private function preferenceKey(string $channel, ?string $topic): string
    {
        return sprintf('%s:%s', $channel, $topic ?? '_');
    }
}
