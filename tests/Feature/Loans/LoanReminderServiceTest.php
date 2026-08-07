<?php

namespace Tests\Feature\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanNotificationRule;
use App\Models\Member;
use App\Models\Notification;
use App\Models\User;
use App\Services\Loans\LoanReminderService;
use Carbon\Carbon;
use Database\Seeders\LoanNotificationRuleSeeder;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoanReminderServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-05-17 08:00:00');
        Queue::fake();

        // Default rule set: drives the same behaviour the old hard-coded
        // STAGES array provided. Tests can mutate / disable rules as needed.
        $this->seed(LoanNotificationRuleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): LoanReminderService
    {
        return app(LoanReminderService::class);
    }

    /**
     * @param  array<string,mixed>  $installmentAttrs
     */
    private function createInstallment(array $installmentAttrs = []): LoanInstallment
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $loan = Loan::create([
            'member_id' => $member->id,
            'user_id' => $user->id,
            'principal_amount' => '50000.00',
            'annual_interest_rate' => '12.0000',
            'duration_months' => 10,
            'installment_amount' => '5279.10',
            'total_interest_amount' => '2791.00',
            'total_payable_amount' => '52791.00',
            'total_paid_amount' => '0.00',
            'outstanding_balance' => '52791.00',
            'disbursement_date' => '2026-05-01',
            'first_due_date' => '2026-06-01',
            'status' => Loan::STATUS_ACTIVE,
        ]);

        return LoanInstallment::create(array_merge([
            'loan_id' => $loan->id,
            'installment_number' => 1,
            'due_date' => '2026-06-01',
            'opening_balance' => '50000.00',
            'installment_amount' => '5279.10',
            'principal_amount' => '4779.10',
            'interest_amount' => '500.00',
            'paid_amount' => '0.00',
            'remaining_amount' => '5279.10',
            'closing_balance' => '45220.90',
            'status' => LoanInstallment::STATUS_UPCOMING,
        ], $installmentAttrs));
    }

    public function test_due_soon_5_days_creates_member_notification(): void
    {
        $installment = $this->createInstallment([
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->assertSame(1, $this->service()->sendReminders());

        $notification = Notification::query()->latest('id')->first();
        $this->assertSame('loan_installment_due_soon', $notification->type);
        $this->assertSame('due_soon_5_days', $notification->data['reminder_stage']);
        $this->assertSame($installment->id, $notification->data['installment_id']);
        $this->assertSame('loan', $notification->data['notification_category']);
    }

    public function test_due_today_creates_notification(): void
    {
        $this->createInstallment(['due_date' => now()->toDateString()]);

        $this->assertSame(1, $this->service()->sendReminders());

        $this->assertDatabaseHas('notifications', ['type' => 'loan_installment_due_today']);
    }

    public function test_due_today_is_evaluated_in_kathmandu_timezone_not_utc(): void
    {
        // 19:00 UTC = 00:45 the NEXT day in Asia/Kathmandu (+5:45). The UTC
        // calendar date (05-17) and the Kathmandu date (05-18) differ — the
        // window where a UTC-based "today" silently misfires by a day.
        Carbon::setTestNow('2026-05-17 19:00:00');

        // Installment due on the Kathmandu "today".
        $this->createInstallment(['due_date' => '2026-05-18']);

        $this->assertSame(1, $this->service()->sendReminders());

        $notification = Notification::query()->latest('id')->first();
        // Must be "due today" (offset 0), NOT "due tomorrow" (offset -1), which
        // is what a UTC-based day calculation would wrongly select.
        $this->assertSame('due_today', $notification->data['reminder_stage']);
        $this->assertSame('loan_installment_due_today', $notification->type);
    }

    public function test_overdue_3_days_creates_notification(): void
    {
        $this->createInstallment([
            'due_date' => now()->subDays(3)->toDateString(),
            'status' => LoanInstallment::STATUS_OVERDUE,
        ]);

        $this->assertSame(1, $this->service()->sendReminders());

        $notification = Notification::query()->latest('id')->first();
        $this->assertSame('loan_installment_overdue', $notification->type);
        $this->assertSame('overdue_3_days', $notification->data['reminder_stage']);
    }

    public function test_overdue_non_matching_day_is_skipped(): void
    {
        // 4 days overdue is not a reminder point. The recurring (every 7 days
        // past day 7) tail also doesn't include day 4.
        $this->createInstallment([
            'due_date' => now()->subDays(4)->toDateString(),
            'status' => LoanInstallment::STATUS_OVERDUE,
        ]);

        $this->assertSame(0, $this->service()->sendReminders());
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_recurring_overdue_reminder_fires_on_day_14(): void
    {
        // The 7-day-overdue rule recurs every 7 days, so day 14 matches.
        $this->createInstallment([
            'due_date' => now()->subDays(14)->toDateString(),
            'status' => LoanInstallment::STATUS_OVERDUE,
        ]);

        $this->assertSame(1, $this->service()->sendReminders());
        $this->assertSame('overdue_7_days', Notification::query()->latest('id')->first()->data['reminder_stage']);
    }

    public function test_no_duplicate_notification_on_second_run_same_day(): void
    {
        $this->createInstallment(['due_date' => now()->addDays(3)->toDateString()]);

        $this->assertSame(1, $this->service()->sendReminders());
        $this->assertSame(0, $this->service()->sendReminders());
        $this->assertSame(1, Notification::query()->count());
    }

    public function test_paid_installment_is_not_notified(): void
    {
        $this->createInstallment([
            'due_date' => now()->toDateString(),
            'status' => LoanInstallment::STATUS_PAID,
            'paid_amount' => '5279.10',
            'remaining_amount' => '0.00',
        ]);

        $this->assertSame(0, $this->service()->sendReminders());
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_partially_paid_installment_uses_remaining_amount(): void
    {
        $this->createInstallment([
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => LoanInstallment::STATUS_PARTIALLY_PAID,
            'paid_amount' => '3279.10',
            'remaining_amount' => '2000.00',
        ]);

        $this->assertSame(1, $this->service()->sendReminders());

        $notification = Notification::query()->latest('id')->first();
        $this->assertStringContainsString('2,000.00', $notification->body_en);
        $this->assertSame('2000.00', $notification->data['remaining_amount']);
    }

    public function test_disabling_a_rule_drops_its_notifications(): void
    {
        LoanNotificationRule::query()->where('stage_key', 'due_soon_5_days')->update(['is_active' => false]);

        $this->createInstallment(['due_date' => now()->addDays(5)->toDateString()]);

        $this->assertSame(0, $this->service()->sendReminders());
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_custom_offset_rule_fires_on_its_configured_day(): void
    {
        LoanNotificationRule::query()->create([
            'stage_key' => 'due_in_10_days',
            'label_en' => 'Due in 10 days',
            'label_ne' => '१० दिनमा बाँकी',
            'offset_days' => -10,
            'recurring_every_days' => null,
            'is_active' => true,
            'sort_order' => 5,
        ]);

        $this->createInstallment(['due_date' => now()->addDays(10)->toDateString()]);

        $this->assertSame(1, $this->service()->sendReminders());

        $notification = Notification::query()->latest('id')->first();
        $this->assertSame('due_in_10_days', $notification->data['reminder_stage']);
        $this->assertSame('loan_installment_due_soon', $notification->type);
    }

    public function test_no_rules_means_no_notifications_sent(): void
    {
        LoanNotificationRule::query()->delete();

        $this->createInstallment(['due_date' => now()->toDateString()]);

        $this->assertSame(0, $this->service()->sendReminders());
        $this->assertSame(0, Notification::query()->count());
    }
}
