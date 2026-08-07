<?php

namespace App\Livewire\User\Notifications;

use App\Models\Notification;
use App\Services\Notifications\NotificationInboxService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\WithPagination;

class Feed extends Component
{
    use WithPagination;

    public string $filter = 'all';

    protected $paginationTheme = 'tailwind';

    protected NotificationInboxService $inbox;

    protected array $channelIcons = [
        'in_app' => 'ph-duotone ph-bell-ringing',
        'push' => 'ph-duotone ph-paper-plane-tilt',
        'sms' => 'ph-duotone ph-chat-circle-text',
        'email' => 'ph-duotone ph-envelope',
    ];

    public function boot(NotificationInboxService $inbox): void
    {
        $this->inbox = $inbox;
    }

    public function updatingFilter(): void
    {
        $this->resetPage();
    }

    public function markRead(int $notificationId): void
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        if (! $this->inbox->queryForUser($user)->where('id', $notificationId)->exists()) {
            return;
        }

        $this->inbox->markAsRead($user, [$notificationId]);
        $this->resetPage();

        $this->dispatch('notify', type: 'success', message: __('notifications.feed.toast_marked'));
    }

    public function markAll(): void
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        $updated = $this->inbox->markAsRead($user);
        $this->resetPage();

        if ($updated > 0) {
            $this->dispatch('notify', type: 'success', message: __('notifications.feed.toast_marked_all'));
        }
    }

    public function render(): View
    {
        $user = auth()->user();

        if (! $user) {
            abort(403);
        }

        $locale = app()->getLocale();

        $query = $this->inbox->queryForUser($user)
            ->with(['reads' => fn ($relation) => $relation->where('user_id', $user->id)])
            ->orderByDesc('sent_at')
            ->orderByDesc('id');

        if ($this->filter === 'unread') {
            $query->whereDoesntHave('reads', fn ($relation) => $relation->where('user_id', $user->id));
        }

        $notifications = $query->paginate(10);

        $notifications->setCollection(
            $notifications->getCollection()->map(function (Notification $notification) use ($locale) {
                $sentAt = $notification->sent_at ?? $notification->created_at ?? Carbon::now();
                $channels = $this->inbox->channelsFromMask($notification->channel_mask);

                return [
                    'id' => $notification->id,
                    'title' => $notification->localizedTitle($locale),
                    'body' => $notification->localizedBody($locale),
                    'link' => $notification->link,
                    'channels' => $channels,
                    'channel_icons' => collect($channels)
                        ->map(fn ($channel) => $this->channelIcons[$channel] ?? 'ph-broadcast-duotone')
                        ->all(),
                    'read' => $notification->reads->isNotEmpty(),
                    'sent_at' => $sentAt?->format('Y-m-d H:i'),
                    'sent_at_human' => $sentAt?->diffForHumans(),
                ];
            })
        );

        return view('livewire.user.notifications.feed', [
            'notifications' => $notifications,
            'unreadCount' => $this->inbox->unreadCount($user),
        ]);
    }
}
