<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Loans\LoanDueRemindersTable;
use App\Models\AdminUser;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoanDueRemindersTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-17 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string,mixed>  $installmentAttrs
     */
    private function createInstallment(string $loanNumber, array $installmentAttrs): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $loan = Loan::create([
            'loan_number' => $loanNumber,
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

        LoanInstallment::create(array_merge([
            'loan_id' => $loan->id,
            'installment_number' => 1,
            'opening_balance' => '50000.00',
            'installment_amount' => '5279.10',
            'principal_amount' => '4779.10',
            'interest_amount' => '500.00',
            'paid_amount' => '0.00',
            'remaining_amount' => '5279.10',
            'closing_balance' => '45220.90',
        ], $installmentAttrs));
    }

    public function test_panel_lists_upcoming_and_overdue_installments(): void
    {
        $this->createInstallment('LN-2026-0001', [
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => LoanInstallment::STATUS_UPCOMING,
        ]);
        $this->createInstallment('LN-2026-0002', [
            'due_date' => now()->subDays(5)->toDateString(),
            'status' => LoanInstallment::STATUS_OVERDUE,
        ]);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(LoanDueRemindersTable::class)
            ->assertOk()
            ->assertSee('LN-2026-0001')
            ->assertSee('LN-2026-0002');
    }

    public function test_panel_excludes_paid_and_far_future_installments(): void
    {
        $this->createInstallment('LN-2026-0100', [
            'due_date' => now()->toDateString(),
            'status' => LoanInstallment::STATUS_PAID,
            'paid_amount' => '5279.10',
            'remaining_amount' => '0.00',
        ]);
        $this->createInstallment('LN-2026-0200', [
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => LoanInstallment::STATUS_UPCOMING,
        ]);

        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(LoanDueRemindersTable::class)
            ->assertOk()
            ->assertDontSee('LN-2026-0100')
            ->assertDontSee('LN-2026-0200');
    }
}
