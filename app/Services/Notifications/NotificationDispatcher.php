<?php

namespace App\Services\Notifications;

use App\Jobs\Notifications\SendEmailNotificationJob;
use App\Jobs\Notifications\SendPushNotificationJob;
use App\Jobs\Notifications\SendSmsNotificationJob;
use App\Models\Notification;
use App\Models\NotificationAudience;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Services\Audience\AudienceResolver;
use App\Services\Notifications\Exceptions\NotificationDispatchException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NotificationDispatcher
{
    public const CHANNEL_IN_APP = 1;

    public const CHANNEL_PUSH = 2;

    public const CHANNEL_SMS = 4;

    public const CHANNEL_EMAIL = 8;

    /**
     * Member-only notification categories. A non-member (`users.is_member =
     * false`) is withheld from these — notices/news, loan activity, support
     * tickets, and chat — until they actually become a member. Every other
     * type is delivered regardless of membership: this includes the
     * membership lifecycle (approval / welcome) and the registered-user
     * features a non-member legitimately participates in (business listings,
     * training enrolments, professional applications).
     */
    public const NON_MEMBER_BLOCKED_TYPES = [
        'notice',
        'notice_published',
        'news',
        'chat_message',
    ];

    /** Type prefixes withheld from non-members (loan_* and support_ticket_*). */
    public const NON_MEMBER_BLOCKED_PREFIXES = [
        'loan_',
        'support_ticket_',
    ];

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly PushNotifier $pushNotifier,
        private readonly SmsNotifier $smsNotifier,
        private readonly EmailNotifier $emailNotifier,
        private readonly AudienceResolver $audienceResolver,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     */
    public function dispatch(array $payload): Notification
    {
        $channelMask = (int) ($payload['channel_mask'] ?? self::CHANNEL_IN_APP);

        if ($channelMask === 0) {
            throw new NotificationDispatchException('At least one channel must be selected.');
        }

        if (! ($channelMask & self::CHANNEL_IN_APP)) {
            // Always ensure in-app presence since it is the authoritative inbox.
            $channelMask |= self::CHANNEL_IN_APP;
        }

        if (! empty($payload['send_email'])) {
            $channelMask |= self::CHANNEL_EMAIL;
        }

        /** @var NotificationAudience|null $audience */
        $audience = $payload['audience'] ?? null;
        $audienceFilters = (array) ($payload['audience_filters'] ?? []);

        $environment = (string) ($payload['environment'] ?? app()->environment());
        if (! in_array($environment, ['production', 'staging', 'development'], true)) {
            $environment = 'production';
        }

        if ($audience instanceof NotificationAudience) {
            $audienceFilters = array_merge($audienceFilters, $audience->filters ?? []);
        }

        return $this->db->transaction(function () use ($payload, $channelMask, $audienceFilters, $environment) {
            $type = (string) ($payload['type'] ?? '');
            $targetUserId = isset($payload['user_id']) ? (int) $payload['user_id'] : null;

            // A notification addressed to a single user must respect the
            // membership gate: member-only categories (notices, news, loans,
            // support, chat) are withheld from non-members. When such a type
            // is aimed at a non-member, skip entirely — no notification
            // record, no in-app inbox row, no push — so they never see it
            // until they actually become a member.
            if ($targetUserId !== null && ! $this->userMayReceiveType($targetUserId, $type)) {
                return new Notification([
                    'user_id' => $targetUserId,
                    'type' => $type,
                ]);
            }

            /** @var Notification $notification */
            $notification = Notification::query()->create([
                'user_id' => $payload['user_id'] ?? null,
                'topic' => $payload['topic'] ?? null,
                'type' => $payload['type'],
                'notice_id' => $payload['notice_id'] ?? null,
                'title_en' => $payload['title_en'] ?? null,
                'title_ne' => $payload['title_ne'] ?? null,
                'body_en' => $payload['body_en'] ?? null,
                'body_ne' => $payload['body_ne'] ?? null,
                'link' => $payload['link'] ?? null,
                'data' => $payload['data'] ?? null,
                'channel_mask' => $channelMask,
                'scheduled_at' => $payload['scheduled_at'] ?? null,
                'sent_at' => $payload['sent_at'] ?? now(),
                'created_by' => $payload['created_by'] ?? null,
            ]);

            $recipientIds = $this->determineRecipientIds($payload, $audienceFilters);

            // Withhold non-membership notifications from any non-member that
            // an explicit target list / audience may have included. The
            // single-user path is already gated above; this covers
            // target_user_ids and audience-resolved recipients.
            $recipientIds = $this->filterRecipientsByMembership($recipientIds, $type);

            if ($recipientIds->isEmpty() && $notification->user_id) {
                $recipientIds = collect([$notification->user_id]);
            }

            $queuePush = $notification->usesChannel('push');
            $queueSms = $notification->usesChannel('sms') && (bool) config('notifications.sms.enabled', false);
            $queueEmail = $notification->usesChannel('email') && (bool) config('notifications.email.enabled', true);

            $this->syncRecipients($notification, $recipientIds, $queuePush || $queueSms || $queueEmail);

            if ($notification->recipients()->count() === 0 && ! $notification->user_id) {
                return $notification;
            }

            if ($payload['attach_notice'] ?? false) {
                $notification->setRelation('notice', $payload['attach_notice']);
            }

            $this->enqueueChannels($notification, $queuePush, $queueSms, $queueEmail, $payload['queued_by'] ?? null, $environment);

            return $notification;
        });
    }

    /**
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $audienceFilters
     */
    private function determineRecipientIds(array $payload, array $audienceFilters): Collection
    {
        if (! empty($payload['user_id'])) {
            return collect([(int) $payload['user_id']]);
        }

        $ids = collect($payload['target_user_ids'] ?? [])->map(static fn ($id) => (int) $id);

        // Mirror the pre-extraction the resolver also performs so the
        // "no filters left" short-circuits below match prior behavior exactly.
        $strippedFilters = $audienceFilters;
        $audienceBroadcast = (bool) ($strippedFilters['broadcast'] ?? false);
        Arr::pull($strippedFilters, 'include_admins');
        Arr::forget($strippedFilters, ['environment']);
        $strippedFilters = Arr::except($strippedFilters, ['broadcast']);

        $broadcast = (bool) ($payload['broadcast'] ?? $audienceBroadcast);

        if (! $broadcast && empty($strippedFilters) && $ids->isNotEmpty()) {
            return $ids->unique();
        }

        if (! $broadcast && empty($strippedFilters) && $ids->isEmpty()) {
            return collect();
        }

        // Audience resolution is shared with the voting module via
        // AudienceResolver (single source of truth). Pass the payload-level
        // broadcast back into the filter array so the resolver applies the
        // same is_member gate even when broadcast came from the payload rather
        // than the audience filters.
        $resolverFilters = $audienceFilters;
        if ($broadcast) {
            $resolverFilters['broadcast'] = true;
        }

        return $this->audienceResolver
            ->resolveUserIds($resolverFilters)
            ->merge($ids)
            ->unique();
    }

    /**
     * Whether a notification type is a member-only category, withheld from
     * non-members. Matches the exact blocklist plus the loan_* / support_ticket_*
     * prefixes.
     */
    private function isMemberOnlyType(string $type): bool
    {
        if (in_array($type, self::NON_MEMBER_BLOCKED_TYPES, true)) {
            return true;
        }

        foreach (self::NON_MEMBER_BLOCKED_PREFIXES as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a single targeted user may receive a notification of this type.
     * Non-member-blocked types require the user to be an active member;
     * everything else passes for any user.
     */
    private function userMayReceiveType(int $userId, string $type): bool
    {
        if (! $this->isMemberOnlyType($type)) {
            return true;
        }

        return (bool) User::query()->whereKey($userId)->value('is_member');
    }

    /**
     * Drop non-members from a resolved recipient set for member-only types.
     * No-op for unrestricted types and empty sets.
     */
    private function filterRecipientsByMembership(Collection $recipientIds, string $type): Collection
    {
        if ($recipientIds->isEmpty() || ! $this->isMemberOnlyType($type)) {
            return $recipientIds;
        }

        return User::query()
            ->whereIn('id', $recipientIds->all())
            ->where('is_member', true)
            ->pluck('id');
    }

    private function syncRecipients(Notification $notification, Collection $recipientIds, bool $hasAsyncChannel): void
    {
        $existing = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('id', 'user_id');

        $now = now();

        foreach ($recipientIds as $userId) {
            $recipient = NotificationRecipient::query()->firstOrNew([
                'notification_id' => $notification->id,
                'user_id' => $userId,
            ]);

            $recipient->status = NotificationRecipient::STATUS_PENDING;

            // Assign once and preserve across re-syncs so a re-queued SMS job
            // reuses the same Idempotency-Key and never double-charges.
            if (! $recipient->exists || blank($recipient->idempotency_key)) {
                $recipient->idempotency_key = (string) Str::uuid();
            }

            $recipient->save();
        }

        if ($hasAsyncChannel) {
            NotificationRecipient::query()
                ->where('notification_id', $notification->id)
                ->where('status', NotificationRecipient::STATUS_PENDING)
                ->update([
                    'status' => NotificationRecipient::STATUS_QUEUED,
                    'queued_at' => $now,
                ]);
        } else {
            NotificationRecipient::query()
                ->where('notification_id', $notification->id)
                ->update([
                    'status' => NotificationRecipient::STATUS_SENT,
                    'delivered_at' => $now,
                ]);
        }
    }

    private function enqueueChannels(Notification $notification, bool $queuePush, bool $queueSms, bool $queueEmail, ?int $queuedBy, string $environment): void
    {
        if ($queuePush) {
            $job = $notification->jobs()->create([
                'channel' => 'push',
                'status' => 'queued',
                'attempts' => 0,
                'queued_by' => $queuedBy,
                'environment' => $environment,
                'log_context' => [
                    'environment' => $environment,
                    'channel' => 'push',
                    'queued_at' => now()->toIso8601String(),
                ],
            ]);

            dispatch(new SendPushNotificationJob($job->id));
        }

        if ($queueSms) {
            $job = $notification->jobs()->create([
                'channel' => 'sms',
                'status' => 'queued',
                'attempts' => 0,
                'queued_by' => $queuedBy,
                'environment' => $environment,
                'log_context' => [
                    'environment' => $environment,
                    'channel' => 'sms',
                    'queued_at' => now()->toIso8601String(),
                ],
            ]);

            dispatch(new SendSmsNotificationJob($job->id));
        }

        if ($queueEmail) {
            $job = $notification->jobs()->create([
                'channel' => 'email',
                'status' => 'queued',
                'attempts' => 0,
                'queued_by' => $queuedBy,
                'environment' => $environment,
                'log_context' => [
                    'environment' => $environment,
                    'channel' => 'email',
                    'queued_at' => now()->toIso8601String(),
                ],
            ]);

            dispatch(new SendEmailNotificationJob($job->id));
        }
    }
}
