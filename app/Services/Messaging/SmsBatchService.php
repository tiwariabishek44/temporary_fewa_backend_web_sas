<?php

namespace App\Services\Messaging;

use App\Jobs\Messaging\SendSmsBatchJob;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\SmsBatch;
use App\Models\SmsBatchRecipient;
use App\Support\Messaging\SmsRecipientQuery;
use App\Support\Phone\Exceptions\InvalidPhoneNumberException;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SmsBatchService
{
    public function __construct(private readonly DatabaseManager $db) {}

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>  $selectedUserIds
     */
    public function queue(
        AdminUser $creator,
        string $messageTemplate,
        array $filters,
        array $selectedUserIds,
        string $scope = 'selected'
    ): SmsBatch {
        $normalizedTemplate = $this->normalizeTemplate($messageTemplate);
        $this->validatePlaceholders($normalizedTemplate);

        $selectedUserIds = array_values(array_unique(array_filter(array_map('intval', $selectedUserIds))));
        $scope = $scope === 'all' ? 'all' : 'selected';

        if ($scope === 'selected' && $selectedUserIds === []) {
            throw ValidationException::withMessages([
                'recipients' => __('messaging.sms.errors.no_recipients_selected'),
            ]);
        }

        return $this->db->transaction(function () use (
            $creator,
            $normalizedTemplate,
            $filters,
            $selectedUserIds,
            $scope
        ) {
            $batch = SmsBatch::query()->create([
                'created_by' => $creator->id,
                'message_template' => $normalizedTemplate,
                'filters_snapshot' => $this->snapshotFilters($filters),
                'manual_recipient_ids' => $scope === 'selected' ? $selectedUserIds : null,
                'status' => SmsBatch::STATUS_QUEUED,
                'queued_at' => now(),
            ]);

            $counts = $this->materializeRecipients(
                $batch,
                $filters,
                $selectedUserIds,
                $scope === 'all'
            );

            if ($counts['total'] === 0) {
                throw ValidationException::withMessages([
                    'recipients' => __('messaging.sms.errors.no_recipients_match'),
                ]);
            }

            $hasPending = $counts['pending'] > 0;
            $batch->forceFill([
                'total_recipients' => $counts['total'],
                'sent_count' => 0,
                'failed_count' => 0,
                'skipped_count' => $counts['skipped'],
                'status' => $hasPending ? SmsBatch::STATUS_QUEUED : SmsBatch::STATUS_COMPLETED,
                'completed_at' => $hasPending ? null : now(),
            ])->save();

            if (! $hasPending) {
                return $batch;
            }

            SendSmsBatchJob::dispatch($batch->id);

            return $batch;
        });
    }

    private function normalizeTemplate(string $template): string
    {
        $template = trim($template);

        if ($template === '') {
            throw ValidationException::withMessages([
                'message' => __('messaging.sms.errors.message_required'),
            ]);
        }

        $stripped = strip_tags($template);

        if ($stripped !== $template) {
            throw ValidationException::withMessages([
                'message' => __('messaging.sms.errors.text_only'),
            ]);
        }

        if (mb_strlen($template) > 480) {
            throw ValidationException::withMessages([
                'message' => __('messaging.sms.errors.too_long'),
            ]);
        }

        return $template;
    }

    private function validatePlaceholders(string $template): void
    {
        preg_match_all('/{{\s*(.+?)\s*}}/', $template, $matches);

        if (empty($matches[1])) {
            return;
        }

        foreach ($matches[1] as $placeholder) {
            if ($placeholder !== 'name') {
                throw ValidationException::withMessages([
                    'message' => __('messaging.sms.errors.unsupported_placeholder', ['placeholder' => $placeholder]),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>  $selectedUserIds
     * @return array{total:int, pending:int, skipped:int}
     */
    private function materializeRecipients(
        SmsBatch $batch,
        array $filters,
        array $selectedUserIds,
        bool $includeAllMatching
    ): array {
        $query = SmsRecipientQuery::build($filters);

        if (! $includeAllMatching) {
            $query->whereHas('user', function ($userQuery) use ($selectedUserIds): void {
                $userQuery->whereIn('users.id', $selectedUserIds);
            });
        }

        $totals = [
            'total' => 0,
            'pending' => 0,
            'skipped' => 0,
        ];

        /** @var Collection<int, Member> $members */
        $query->chunkById(200, function (Collection $members) use ($batch, &$totals): void {
            foreach ($members as $member) {
                $user = $member->user;

                if (! $user) {
                    continue;
                }

                $phone = $user->phone;
                $status = SmsBatchRecipient::STATUS_PENDING;
                $error = null;

                if (! $phone) {
                    $status = SmsBatchRecipient::STATUS_SKIPPED;
                    $error = __('messaging.sms.errors.phone_missing');
                } else {
                    try {
                        $phone = PhoneNumber::assertTenDigits($phone);
                    } catch (InvalidPhoneNumberException) {
                        $status = SmsBatchRecipient::STATUS_SKIPPED;
                        $error = __('messaging.sms.errors.phone_invalid');
                    }
                }

                $messageBody = $this->renderMessageBody($batch->message_template, (string) $user->name);

                SmsBatchRecipient::query()->create([
                    'sms_batch_id' => $batch->id,
                    'user_id' => $user->id,
                    'phone' => $phone ?: '0000000000',
                    'name_snapshot' => (string) $user->name,
                    'message_body' => $messageBody,
                    'status' => $status,
                    // Persisted up front so a re-queued SendSmsBatchJob reuses
                    // the same Idempotency-Key and never double-charges.
                    'idempotency_key' => (string) Str::uuid(),
                    'error_message' => $error,
                    'queued_at' => $status === SmsBatchRecipient::STATUS_PENDING ? now() : null,
                ]);

                $totals['total']++;

                if ($status === SmsBatchRecipient::STATUS_PENDING) {
                    $totals['pending']++;
                }

                if ($status === SmsBatchRecipient::STATUS_SKIPPED) {
                    $totals['skipped']++;
                }
            }
        });

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function snapshotFilters(array $filters): array
    {
        return [
            'types' => array_values(array_filter(array_map('intval', Arr::get($filters, 'types', [])))),
            'states' => array_values(array_filter(array_map('strtolower', Arr::get($filters, 'states', [])))),
            'with_phone_only' => (bool) Arr::get($filters, 'with_phone_only', true),
            'active_only' => (bool) Arr::get($filters, 'active_only', false),
            'search' => (string) Arr::get($filters, 'search', ''),
        ];
    }

    private function renderMessageBody(string $template, ?string $name): string
    {
        $replacement = trim((string) $name);

        if ($replacement === '') {
            $replacement = __('messaging.sms.defaults.name');
        }

        return str_replace('{{name}}', $replacement, $template);
    }
}
