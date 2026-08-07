<?php

namespace Tests\Feature\Loans;

use App\Livewire\Admin\Loans\LoanForm;
use App\Models\AdminUser;
use App\Models\Loan;
use App\Models\LoanRepaymentFrequency;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The loan form takes an explicit installment COUNT (not a duration in months)
 * so non-monthly frequencies produce the correct number of installments. These
 * tests pin that the schedule honours the chosen frequency.
 */
class LoanFormFrequencyTest extends TestCase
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

    private function adminWithLoanCreate(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $perm = \App\Models\Permission::query()->firstOrCreate(
            ['name' => 'loans.create'],
            ['display_name' => 'Create loans', 'group' => 'loans'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        return $admin;
    }

    private function frequency(string $unit, int $count): LoanRepaymentFrequency
    {
        return LoanRepaymentFrequency::query()->create([
            'name' => ucfirst($unit).' x'.$count,
            'interval_unit' => $unit,
            'interval_count' => $count,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_weekly_loan_creates_exactly_the_chosen_number_of_installments(): void
    {
        $member = $this->member();
        $admin = $this->adminWithLoanCreate();
        $weekly = $this->frequency(LoanRepaymentFrequency::UNIT_WEEKS, 1);

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '50000')
            ->set('annualInterestRate', '0')
            ->set('repaymentFrequencyId', $weekly->id)
            ->set('numberOfInstallments', 10)
            ->set('disbursementDate', '2026-05-26')
            ->set('firstDueDate', '2026-06-02')
            ->call('save')
            ->assertHasNoErrors();

        $loan = Loan::query()->latest('id')->firstOrFail();
        $installments = $loan->installments()->orderBy('installment_number')->get();

        // Exactly 10 weekly installments — NOT 10 "months".
        $this->assertCount(10, $installments);
        // One week apart: installment 10 falls 9 weeks after the first due date.
        $this->assertSame('2026-06-02', $installments->first()->due_date->toDateString());
        $this->assertSame('2026-08-04', $installments->last()->due_date->toDateString());
        $this->assertSame('2026-08-04', Carbon::parse($loan->last_due_date)->toDateString());
        // 0% interest, 50000 / 10 = 5000 per installment.
        $this->assertEqualsWithDelta(50000.0, (float) $loan->total_payable_amount, 0.01);
    }

    public function test_quarterly_loan_spans_correct_months_and_derives_duration(): void
    {
        $member = $this->member();
        $admin = $this->adminWithLoanCreate();
        $quarterly = $this->frequency(LoanRepaymentFrequency::UNIT_MONTHS, 3);

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '40000')
            ->set('annualInterestRate', '0')
            ->set('repaymentFrequencyId', $quarterly->id)
            ->set('numberOfInstallments', 4)
            ->set('disbursementDate', '2026-05-26')
            ->set('firstDueDate', '2026-06-15')
            ->call('save')
            ->assertHasNoErrors();

        $loan = Loan::query()->latest('id')->firstOrFail();

        $this->assertSame(4, $loan->installments()->count());
        // 4 quarterly installments: last is 9 months after the first.
        $this->assertSame('2027-03-15', Carbon::parse($loan->last_due_date)->toDateString());
        // duration_months derived from count + frequency: 4 quarters = 12 months.
        $this->assertSame(12, (int) $loan->duration_months);
    }

    public function test_zero_interest_loan_still_renders_a_schedule_preview(): void
    {
        $admin = $this->adminWithLoanCreate();
        $member = $this->member();
        $monthly = LoanRepaymentFrequency::query()->firstOrCreate(
            ['interval_unit' => LoanRepaymentFrequency::UNIT_MONTHS, 'interval_count' => 1],
            ['name' => 'Monthly', 'is_active' => true, 'sort_order' => 1],
        );

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '50000')
            ->set('repaymentFrequencyId', $monthly->id)
            ->set('numberOfInstallments', 10)
            ->set('firstDueDate', '2026-07-01')
            ->set('annualInterestRate', '0') // 0% must NOT blank the preview
            ->assertCount('schedulePreview', 10);
    }
}
