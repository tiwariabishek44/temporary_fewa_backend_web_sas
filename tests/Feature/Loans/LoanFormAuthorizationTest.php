<?php

namespace Tests\Feature\Loans;

use App\Livewire\Admin\Loans\LoanForm;
use App\Models\AdminUser;
use App\Models\Loan;
use App\Models\LoanRepaymentFrequency;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * LoanForm is the only write-capable loan component. Authorization must be
 * enforced in the component (Livewire wire actions do not re-traverse route
 * middleware), matching the sibling settings components.
 */
class LoanFormAuthorizationTest extends TestCase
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

    private function grant(AdminUser $admin, string $ability): void
    {
        $perm = Permission::query()->firstOrCreate(
            ['name' => $ability],
            ['display_name' => $ability, 'group' => 'loans']
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);
    }

    public function test_admin_without_loans_create_permission_cannot_open_the_form(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->assertForbidden();
    }

    public function test_admin_with_loans_create_permission_can_create_a_loan(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $this->grant($admin, 'loans.create');

        $member = $this->member();
        $frequency = LoanRepaymentFrequency::query()->firstOrCreate(
            ['interval_unit' => LoanRepaymentFrequency::UNIT_MONTHS, 'interval_count' => 1],
            ['name' => 'Monthly', 'is_active' => true, 'sort_order' => 1],
        );

        Livewire::actingAs($admin, 'admin')
            ->test(LoanForm::class)
            ->call('selectMember', $member->id)
            ->set('principalAmount', '60000')
            ->set('annualInterestRate', '12')
            ->set('repaymentFrequencyId', $frequency->id)
            ->set('numberOfInstallments', 12)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Loan::query()->count());
    }
}
