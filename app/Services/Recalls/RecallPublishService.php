<?php

namespace App\Services\Recalls;

use App\Models\RecallNotice;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;

class RecallPublishService
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function publish(RecallNotice $notice): RecallNotice
    {
        DB::transaction(function () use ($notice): void {
            $locked = RecallNotice::query()->lockForUpdate()->findOrFail($notice->id);

            // Idempotent: no-op if already published or withdrawn.
            if ($locked->isPublished() || $locked->isWithdrawn()) {
                return;
            }

            if ($locked->items()->count() === 0) {
                throw new \DomainException('Recall notice must have at least one item before publishing.');
            }

            $scope = Settings::get('recall.audience_scope', 'registered');

            $locked->update([
                'status'                   => 'published',
                'audience_scope_at_publish' => $scope,
                'published_at'             => now(),
            ]);

            $this->dispatcher->dispatch($this->buildPayload($locked, isWithdrawal: false));

            $notice->refresh();
        });

        return $notice;
    }

    public function withdraw(RecallNotice $notice, ?string $reason = null): RecallNotice
    {
        DB::transaction(function () use ($notice, $reason): void {
            $locked = RecallNotice::query()->lockForUpdate()->findOrFail($notice->id);

            if (! $locked->isPublished()) {
                throw new \DomainException('Only published notices may be withdrawn.');
            }

            $locked->update([
                'status'           => 'withdrawn',
                'withdrawn_at'     => now(),
                'withdrawn_reason' => $reason,
            ]);

            $this->dispatcher->dispatch($this->buildPayload($locked, isWithdrawal: true));

            $notice->refresh();
        });

        return $notice;
    }

    /**
     * Build the payload array expected by NotificationDispatcher::dispatch().
     *
     * NotificationDispatcher takes array $payload and internally creates a
     * Notification record. There are no polymorphic columns on the notifications
     * table; we identify recall notifications via:
     *   - topic = 'recall_notice'
     *   - link  = "/recalls/{id}"
     *   - type  = 'recall_published' | 'recall_withdrawn'
     *
     * Channel mask:
     *   Publish  → IN_APP (1) + PUSH (2) = 3
     *   Withdraw → IN_APP (1) only
     *
     * @return array<string, mixed>
     */
    private function buildPayload(RecallNotice $notice, bool $isWithdrawal): array
    {
        $channelMask = $isWithdrawal
            ? NotificationDispatcher::CHANNEL_IN_APP
            : (NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH);

        $type = $isWithdrawal ? 'recall_withdrawn' : 'recall_published';

        $scope    = $notice->audience_scope_at_publish ?? Settings::get('recall.audience_scope', 'registered');
        $broadcast = ($scope === 'registered');

        return [
            'type'             => $type,
            'topic'            => 'recall_notice',
            'title_en'         => $isWithdrawal
                ? 'Recall Notice Withdrawn: ' . ($notice->title_en ?? '')
                : 'Recall Notice: ' . ($notice->title_en ?? ''),
            'title_ne'         => $isWithdrawal
                ? 'रिकल सूचना फिर्ता: ' . ($notice->title_ne ?? '')
                : 'रिकल सूचना: ' . ($notice->title_ne ?? ''),
            'body_en'          => $notice->description_en ?? $notice->reason_en ?? '',
            'body_ne'          => $notice->description_ne ?? $notice->reason_ne ?? '',
            'link'             => "/recalls/{$notice->id}",
            'channel_mask'     => $channelMask,
            'broadcast'        => $broadcast,
            'audience_filters' => $broadcast ? [] : ['membership_status' => ['active']],
        ];
    }
}
