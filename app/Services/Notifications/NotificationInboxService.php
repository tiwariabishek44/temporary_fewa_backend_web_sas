<?php

namespace App\Services\Notifications;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\NotificationRecipient;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Collection;

class NotificationInboxService
{
    public function queryForUser(User $user): EloquentBuilder
    {
        return Notification::query()
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhereHas('recipients', fn ($relation) => $relation->where('user_id', $user->id))
                    ->orWhere(function ($relation): void {
                        $relation->whereNull('user_id')->whereDoesntHave('recipients');
                    });
            })
            ->whereDoesntHave('reads', fn ($relation) => $relation
                ->where('user_id', $user->id)
                ->whereNotNull('dismissed_at'));
    }

    public function unreadCount(User $user): int
    {
        return $this->queryForUser($user)
            ->whereDoesntHave('reads', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where(fn ($inner) => $inner->whereNotNull('read_at')->orWhereNotNull('dismissed_at')))
            ->count();
    }

    /**
     * @param  list<int>  $notificationIds
     */
    public function markAsRead(User $user, array $notificationIds = []): int
    {
        $query = $this->queryForUser($user)->select('id');

        if (! empty($notificationIds)) {
            $query->whereIn('id', $notificationIds);
        }

        $ids = $query->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        $now = now();
        $payloads = $ids->map(fn ($id) => [
            'notification_id' => $id,
            'user_id' => $user->id,
            'read_at' => $now,
            'dismissed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        NotificationRead::query()->upsert(
            $payloads,
            ['notification_id', 'user_id'],
            ['read_at', 'dismissed_at', 'updated_at']
        );

        NotificationRecipient::query()
            ->whereIn('notification_id', $ids)
            ->where('user_id', $user->id)
            ->update([
                'status' => NotificationRecipient::STATUS_SENT,
                'delivered_at' => $now,
                'error_message' => null,
            ]);

        return $ids->count();
    }

    public function dismiss(User $user, Notification $notification): void
    {
        if (! $this->userCanAccess($user, $notification)) {
            abort(404);
        }

        NotificationRead::query()->updateOrCreate(
            [
                'notification_id' => $notification->id,
                'user_id' => $user->id,
            ],
            [
                'read_at' => now(),
                'dismissed_at' => now(),
            ]
        );
    }

    public function userCanAccess(User $user, Notification $notification): bool
    {
        $dismissed = NotificationRead::query()
            ->where('notification_id', $notification->id)
            ->where('user_id', $user->id)
            ->whereNotNull('dismissed_at')
            ->exists();

        if ($dismissed) {
            return false;
        }

        if ($notification->user_id && $notification->user_id === $user->id) {
            return true;
        }

        if ($notification->recipients()->where('user_id', $user->id)->exists()) {
            return true;
        }

        if (! $notification->user_id && ! $notification->recipients()->exists()) {
            return true;
        }

        return false;
    }

    public function channelsFromMask(int $mask): array
    {
        $channels = ['in_app'];

        if ($mask & NotificationDispatcher::CHANNEL_PUSH) {
            $channels[] = 'push';
        }

        if ($mask & NotificationDispatcher::CHANNEL_SMS) {
            $channels[] = 'sms';
        }

        if ($mask & NotificationDispatcher::CHANNEL_EMAIL) {
            $channels[] = 'email';
        }

        return $channels;
    }
}
