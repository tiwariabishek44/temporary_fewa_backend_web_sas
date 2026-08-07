<?php

namespace Tests\Feature\Loans;

use App\Livewire\Admin\Loans\LoanForm;
use App\Models\AdminUser;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanPayment;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BackdatedLoanCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-26 08:00:00');
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function member(): Member
    {
        $user = User::factory()->create(['is_member' => true]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    private function admin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $perm = \App\Models\Permission::query()->firstOrCreate(
            ['name' => 'loans.create'],
            ['display_name' => 'Create loans', 'group' => 'loans'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        return $admin;
    }

    public function test_backdated_loan_with_partial_history_marks_overdue_and_records_payment(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        // 120,000 over 12 months at 0% = 10,000 / installment. First due 7+ months
        // ago (day 15 to avoid colliding with today's day 26). 55,000 already paid
        // = 5 installments in full + 5,000 partial on the 6th.
        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '120000')
            ->set('annualInterestRate', '0')
            ->set('numberOfInstallments', 12)
            ->set('disbursementDate', '2025-09-15')
            ->set('firstDueDate', '2025-10-15')
            ->set('amountAlreadyPaid', '55000')
            ->set('paidAsOfDate', '2026-03-20')
            ->call('save')
            ->assertHasNoErrors();

        $loan = Loan::query()->latest('id')->firstOrFail();

        // Audit-trail payment exists, flagged as an opening-balance entry.
        $payment = LoanPayment::query()->where('loan_id', $loan->id)->firstOrFail();
        $this->assertSame('other', $payment->payment_method);
        $this->assertSame(__('loans.opening_balance_note'), $payment->notes);
        $this->assertEquals(55000.0, (float) $payment->amount);

        $installments = $loan->installments()->orderBy('installment_number')->get();

        // First five fully paid.
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->assertSame(LoanInstallment::STATUS_PAID, $installments[$n - 1]->status, "installment {$n}");
        }
        // Sixth partially paid and past due -> overdue, with the partial recorded.
        $this->assertSame(LoanInstallment::STATUS_OVERDUE, $installments[5]->status);
        $this->assertEquals(5000.0, (float) $installments[5]->paid_amount);
        // Remaining past-due installments overdue.
        $this->assertSame(LoanInstallment::STATUS_OVERDUE, $installments[6]->status);
        $this->assertSame(LoanInstallment::STATUS_OVERDUE, $installments[7]->status);
        // Future installments stay upcoming.
        $this->assertSame(LoanInstallment::STATUS_UPCOMING, $installments[8]->status);
        $this->assertSame(LoanInstallment::STATUS_UPCOMING, $installments[11]->status);

        $loan->refresh();
        $this->assertSame(Loan::STATUS_OVERDUE, $loan->status);
        $this->assertEquals(65000.0, (float) $loan->outstanding_balance);
        $this->assertEquals(55000.0, (float) $loan->total_paid_amount);
    }

    public function test_backdated_loan_fully_paid_is_completed_on_creation(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '0')
            ->set('numberOfInstallments', 12)
            ->set('disbursementDate', '2025-04-15')
            ->set('firstDueDate', '2025-05-15')
            ->set('amountAlreadyPaid', '60000')
            ->call('save')
            ->assertHasNoErrors();

        $loan = Loan::query()->latest('id')->firstOrFail();

        $this->assertSame(Loan::STATUS_COMPLETED, $loan->status);
        $this->assertNotNull($loan->completed_at);
        $this->assertEquals(0.0, (float) $loan->outstanding_balance);
        $this->assertSame(0, $loan->installments()->where('status', '!=', LoanInstallment::STATUS_PAID)->count());
        $this->assertDatabaseMissing('notifications', ['type' => 'loan_created']);
    }

    public function test_amount_already_paid_exceeding_total_is_rejected(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '0')
            ->set('numberOfInstallments', 12)
            ->set('disbursementDate', '2025-04-15')
            ->set('firstDueDate', '2025-05-15')
            ->set('amountAlreadyPaid', '999999')
            ->call('save')
            ->assertHasErrors('amountAlreadyPaid');

        $this->assertSame(0, Loan::query()->count());
    }

    public function test_zero_already_paid_future_first_due_is_normal_active_loan(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        // Use the defaults from mount(): disbursement today, first due next month.
        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '12')
            ->set('numberOfInstallments', 12)
            ->call('save')
            ->assertHasNoErrors();

        $loan = Loan::query()->latest('id')->firstOrFail();

        $this->assertSame(Loan::STATUS_ACTIVE, $loan->status);
        $this->assertSame(12, $loan->installments()->where('status', LoanInstallment::STATUS_UPCOMING)->count());
        $this->assertDatabaseHas('notifications', ['type' => 'loan_created']);
        $this->assertSame(0, LoanPayment::query()->count());
    }

    public function test_loan_due_today_is_live_and_notifies_member(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        // Disbursed yesterday, first installment due TODAY — a live loan, not a
        // historical backdated entry, so the member must still be notified.
        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '0')
            ->set('numberOfInstallments', 12)
            ->set('disbursementDate', '2026-05-25')
            ->set('firstDueDate', '2026-05-26')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('notifications', ['type' => 'loan_created']);
    }

    public function test_backdated_entry_suppresses_member_notifications(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '0')
            ->set('numberOfInstallments', 12)
            ->set('disbursementDate', '2025-04-15')
            ->set('firstDueDate', '2025-05-15')
            ->set('amountAlreadyPaid', '20000')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('notifications', ['type' => 'loan_created']);
    }
}
