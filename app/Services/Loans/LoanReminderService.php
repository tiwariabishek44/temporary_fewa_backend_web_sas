<?php

namespace App\Services\Loans;

use App\Livewire\Admin\Loans\Settings\NotificationTimingSettings;
use App\Models\LoanInstallment;
use App\Models\LoanNotificationRule;
use App\Models\Notification;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;

/**
 * Builds and dispatches loan installment reminder notifications for the
 * current tenant context.
 *
 * Reminder stages are admin-configured via the `loan_notification_rules`
 * table — each active rule fires when today minus the installment's due_date
 * equals offset_days, and (when recurring_every_days is set) every N days
 * after that until the installment is paid.
 *
 * The tenant-iterating wrapper lives in
 * App\Console\Commands\Loans\SendLoanRemindersCommand.
 */
class LoanReminderService
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    /**
     * Send all reminders for unpaid installments in the current tenant,
     * driven by active LoanNotificationRule rows. Returns the count of
     * notifications created.
     */
    public function sendReminders(): int
    {
        $rules = LoanNotificationRule::query()->active()->orderBy('offset_days')->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $tz = $this->timezone();
        $today = now($tz)->startOfDay();
        $sent = 0;

        // Pull all installments that could possibly need a reminder today: any
        // installment with money still owed in a non-paid state. We filter per
        // rule in PHP — far simpler than building one query per rule, and
        // installments-per-tenant is small.
        $installments = LoanInstallment::query()
            ->with(['loan.member.user'])
            ->where('remaining_amount', '>', 0)
            ->whereIn('status', [
                LoanInstallment::STATUS_UPCOMING,
                LoanInstallment::STATUS_DUE,
                LoanInstallment::STATUS_PARTIALLY_PAID,
                LoanInstallment::STATUS_OVERDUE,
            ])
            ->get();

        foreach ($installments as $installment) {
            // Compare calendar dates in the tenant's timezone, not UTC — a
            // UTC "today" misfires by a day for send hours near local midnight.
            $dueDate = Carbon::parse($installment->due_date->toDateString(), $tz)->startOfDay();
            // Signed days from due: negative = before due, 0 = on due day, positive = after due.
            $daysFromDue = (int) round($today->diffInDays($dueDate, false) * -1);

            $matched = $this->matchRule($rules, $daysFromDue);
            if ($matched === null) {
                continue;
            }

            $sent += $this->notifyMember($installment, $matched, $daysFromDue, $today);
        }

        return $sent;
    }

    /**
     * The tenant's configured reminder timezone (falls back to the default if
     * unset or invalid). Day-math and dedup are anchored to this zone so
     * reminders fire on the correct local calendar day, matching the
     * send-hour gate in SendLoanRemindersCommand.
     */
    private function timezone(): string
    {
        $tz = (string) Settings::get('loans.notification_timezone', NotificationTimingSettings::DEFAULT_TIMEZONE);

        try {
            new \DateTimeZone($tz);

            return $tz;
        } catch (\Throwable) {
            return NotificationTimingSettings::DEFAULT_TIMEZONE;
        }
    }

    /**
     * Return the first rule that matches today's offset for the installment,
     * or null. Match order is the rule sort by offset_days (closest-to-due first).
     */
    private function matchRule(iterable $rules, int $daysFromDue): ?LoanNotificationRule
    {
        foreach ($rules as $rule) {
            $offset = (int) $rule->offset_days;
            $recurring = $rule->recurring_every_days !== null ? (int) $rule->recurring_every_days : null;

            // Exact-day match.
            if ($daysFromDue === $offset) {
                return $rule;
            }

            // Recurring tail: only valid past the original offset, in the same
            // direction. For overdue rules (offset > 0), recur on offset+N, offset+2N…
            // For pre-due rules (offset < 0), recur on offset-N, offset-2N… (rare).
            if ($recurring !== null && $recurring > 0) {
                if ($offset >= 0 && $daysFromDue > $offset && (($daysFromDue - $offset) % $recurring) === 0) {
                    return $rule;
                }
                if ($offset < 0 && $daysFromDue < $offset && (($offset - $daysFromDue) % $recurring) === 0) {
                    return $rule;
                }
            }
        }

        return null;
    }

    /**
     * Create one member notification for the installment + rule, unless one
     * already exists for this exact installment + stage today.
     */
    private function notifyMember(LoanInstallment $installment, LoanNotificationRule $rule, int $daysFromDue, Carbon $today): int
    {
        $user = $installment->loan?->member?->user;
        if (! $user) {
            return 0;
        }

        // Dedup within the same tenant-timezone calendar day. created_at is
        // stored in UTC, so compare against the UTC instant of local midnight
        // rather than whereDate(), which would split a single local day across
        // two UTC dates near midnight and re-send.
        $alreadySent = Notification::query()
            ->where('user_id', $user->id)
            ->where('data->installment_id', $installment->id)
            ->where('data->reminder_stage', $rule->stage_key)
            ->where('created_at', '>=', $today->copy()->utc())
            ->exists();

        if ($alreadySent) {
            return 0;
        }

        [$type, $titleEn, $titleNe, $bodyEn, $bodyNe] = $this->buildMessage($installment, $rule, $daysFromDue);

        $this->dispatcher->dispatch([
            'user_id' => $user->id,
            'type' => $type,
            'title_en' => $titleEn,
            'title_ne' => $titleNe,
            'body_en' => $bodyEn,
            'body_ne' => $bodyNe,
            'link' => '/loans/'.$installment->loan_id,
            'data' => [
                'notification_category' => 'loan',
                'reminder_stage' => $rule->stage_key,
                'loan_id' => $installment->loan_id,
                'loan_number' => $installment->loan?->loan_number,
                'installment_id' => $installment->id,
                'installment_number' => $installment->installment_number,
                'due_date' => $installment->due_date->toDateString(),
                'remaining_amount' => (string) $installment->remaining_amount,
                'days_from_due' => $daysFromDue,
            ],
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            'sent_at' => now(),
        ]);

        return 1;
    }

    /**
     * Build [type, title_en, title_ne, body_en, body_ne] for the rule.
     *
     * The labels on the rule itself become the title. The body templates are
     * a small set of localized templates chosen by whether we're before, on,
     * or after the due date.
     *
     * @return array{0:string,1:string,2:string,3:string,4:string}
     */
    private function buildMessage(LoanInstallment $installment, LoanNotificationRule $rule, int $daysFromDue): array
    {
        $amount = number_format((float) $installment->remaining_amount, 2);
        $dueDate = $installment->due_date->format('Y-m-d');

        $titleEn = $rule->label_en;
        $titleNe = $rule->label_ne ?: $rule->label_en;

        if ($daysFromDue < 0) {
            $daysBefore = abs($daysFromDue);

            return [
                'loan_installment_due_soon',
                $titleEn,
                $titleNe,
                "Your loan installment of NPR {$amount} is due on {$dueDate} ({$daysBefore} day(s) from today).",
                "तपाईंको NPR {$amount} ऋण किस्त मिति {$dueDate} (आजबाट {$daysBefore} दिनमा) बाँकी छ।",
            ];
        }

        if ($daysFromDue === 0) {
            return [
                'loan_installment_due_today',
                $titleEn,
                $titleNe,
                "Your loan installment of NPR {$amount} is due today.",
                "तपाईंको NPR {$amount} ऋण किस्त आज बाँकी छ।",
            ];
        }

        return [
            'loan_installment_overdue',
            $titleEn,
            $titleNe,
            "Your loan installment of NPR {$amount} was due on {$dueDate} and is now {$daysFromDue} day(s) overdue. Please make the payment as soon as possible.",
            "तपाईंको NPR {$amount} ऋण किस्त मिति {$dueDate} मा बाँकी थियो र अहिले {$daysFromDue} दिन ढिला भएको छ। कृपया सकेसम्म छिटो भुक्तानी गर्नुहोस्।",
        ];
    }
}
