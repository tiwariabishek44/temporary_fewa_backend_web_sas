<?php

namespace Tests\Unit\Services\Loans;

use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Services\Loans\LoanStatusReconciler;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoanStatusReconcilerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-26 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reconciler(): LoanStatusReconciler
    {
        return app(LoanStatusReconciler::class);
    }

    /**
     * Build a loan with installments. Each $rows entry is
     * [due_date, paid_amount, status].
     *
     * @param  list<array{0:string,1:string,2:string}>  $rows
     */
    private function makeLoan(array $rows, string $loanStatus = Loan::STATUS_ACTIVE): Loan
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $installment = '5000.00';
        $count = count($rows);
        $totalPayable = number_format(5000 * $count, 2, '.', '');

        $loan = Loan::create([
            'member_id' => $member->id,
            'user_id' => $user->id,
            'principal_amount' => $totalPayable,
            'annual_interest_rate' => '0.0000',
            'duration_months' => $count,
            'installment_amount' => $installment,
            'total_interest_amount' => '0.00',
            'total_payable_amount' => $totalPayable,
            'total_paid_amount' => '0.00',
            'outstanding_balance' => $totalPayable,
            'disbursement_date' => '2025-01-01',
            'first_due_date' => $rows[0][0],
            'status' => $loanStatus,
        ]);

        foreach ($rows as $i => [$dueDate, $paid, $status]) {
            $remaining = number_format(5000 - (float) $paid, 2, '.', '');
            LoanInstallment::create([
                'loan_id' => $loan->id,
                'installment_number' => $i + 1,
                'due_date' => $dueDate,
                'opening_balance' => $installment,
                'installment_amount' => $installment,
                'principal_amount' => $installment,
                'interest_amount' => '0.00',
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'closing_balance' => '0.00',
                'status' => $status,
            ]);
        }

        return $loan->fresh();
    }

    public function test_marks_past_due_unpaid_installments_overdue_and_loan_overdue(): void
    {
        $loan = $this->makeLoan([
            ['2026-04-26', '0.00', LoanInstallment::STATUS_UPCOMING],
            ['2026-06-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ]);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(LoanInstallment::STATUS_OVERDUE, $loan->installments()->where('installment_number', 1)->first()->status);
        $this->assertSame(LoanInstallment::STATUS_UPCOMING, $loan->installments()->where('installment_number', 2)->first()->status);
        $this->assertSame(Loan::STATUS_OVERDUE, $loan->fresh()->status);
    }

    public function test_marks_due_today_installment_as_due(): void
    {
        $loan = $this->makeLoan([
            ['2026-05-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ]);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(LoanInstallment::STATUS_DUE, $loan->installments()->first()->status);
        $this->assertSame(Loan::STATUS_ACTIVE, $loan->fresh()->status);
    }

    public function test_leaves_future_installments_upcoming_and_loan_active(): void
    {
        $loan = $this->makeLoan([
            ['2026-06-26', '0.00', LoanInstallment::STATUS_UPCOMING],
            ['2026-07-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ]);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(LoanInstallment::STATUS_UPCOMING, $loan->installments()->where('installment_number', 1)->first()->status);
        $this->assertSame(Loan::STATUS_ACTIVE, $loan->fresh()->status);
    }

    public function test_sets_loan_completed_when_all_paid(): void
    {
        $loan = $this->makeLoan([
            ['2026-04-26', '5000.00', LoanInstallment::STATUS_PAID],
            ['2026-05-01', '5000.00', LoanInstallment::STATUS_PAID],
        ]);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(Loan::STATUS_COMPLETED, $loan->fresh()->status);
        $this->assertNotNull($loan->fresh()->completed_at);
    }

    public function test_is_idempotent_on_repeated_runs(): void
    {
        $loan = $this->makeLoan([
            ['2026-04-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ]);

        $this->reconciler()->reconcile($loan);
        $first = $loan->fresh()->status;
        $this->reconciler()->reconcile($loan->fresh());
        $second = $loan->fresh()->status;

        $this->assertSame(Loan::STATUS_OVERDUE, $first);
        $this->assertSame($first, $second);
    }

    public function test_does_not_touch_completed_or_cancelled_loans(): void
    {
        $loan = $this->makeLoan([
            ['2026-04-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ], Loan::STATUS_CANCELLED);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(Loan::STATUS_CANCELLED, $loan->fresh()->status);
        $this->assertSame(LoanInstallment::STATUS_UPCOMING, $loan->installments()->first()->status);
    }

    public function test_past_due_partially_paid_becomes_overdue(): void
    {
        $loan = $this->makeLoan([
            ['2026-04-26', '2000.00', LoanInstallment::STATUS_PARTIALLY_PAID],
            ['2026-06-26', '0.00', LoanInstallment::STATUS_UPCOMING],
        ]);

        $this->reconciler()->reconcile($loan);

        $this->assertSame(LoanInstallment::STATUS_OVERDUE, $loan->installments()->where('installment_number', 1)->first()->status);
        $this->assertSame(Loan::STATUS_OVERDUE, $loan->fresh()->status);
    }
}
