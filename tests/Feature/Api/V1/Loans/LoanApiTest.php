<?php

namespace Tests\Feature\Api\V1\Loans;

use App\Models\AppSetting;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LoanRepaymentFrequency;
use App\Models\Member;
use App\Models\User;
use App\Support\Settings\Settings;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoanApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.loans'],
            ['value_bool' => true]
        );

        // The module gate reads Settings via a process cache warmed during app
        // boot; without flushing, the freshly-written AppSetting is invisible
        // and every gated endpoint 403s ("module is not installed").
        Settings::flushCache();
    }

    public function test_unauthenticated_user_gets_401(): void
    {
        $this->getJson('/api/v1/loans')->assertUnauthorized();
    }

    public function test_loans_list_returns_cursor_pagination_meta(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/loans')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['items'],
                'meta' => ['cursors' => ['next', 'prev']],
            ])
            ->assertJsonPath('meta.cursors.next', null)
            ->assertJsonPath('meta.cursors.prev', null);
    }

    public function test_member_sees_only_own_loans(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $mine = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $other = Member::factory()->create(['is_active' => true]);

        $myLoan = $this->createLoan($mine);
        $this->createLoan($other);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/loans');

        $response->assertOk()
            ->assertJsonPath('data.items.0.loan_number', $myLoan->loan_number)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_member_with_no_loans_gets_empty_list(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/loans')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_loan_detail_returns_correct_structure(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $loan = $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$loan->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'loan' => ['id', 'loan_number', 'principal_amount', 'status'],
                    'installments',
                    'payments',
                ],
            ]);
    }

    public function test_loan_detail_exposes_monthly_repayment_frequency(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $loan = $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$loan->id}")
            ->assertOk()
            ->assertJsonPath('data.loan.repayment_frequency.name', 'Monthly')
            ->assertJsonPath('data.loan.repayment_frequency.interval_unit', 'months')
            ->assertJsonPath('data.loan.repayment_frequency.interval_count', 1);
    }

    public function test_loan_detail_exposes_custom_repayment_frequency(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $every45 = LoanRepaymentFrequency::create([
            'name' => 'Every 45 days',
            'interval_unit' => 'days',
            'interval_count' => 45,
            'is_active' => true,
            'sort_order' => 50,
        ]);

        $loan = $this->createLoan($member, [
            'loan_repayment_frequency_id' => $every45->id,
            'interval_unit' => 'days',
            'interval_count' => 45,
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$loan->id}")
            ->assertOk()
            ->assertJsonPath('data.loan.repayment_frequency.name', 'Every 45 days')
            ->assertJsonPath('data.loan.repayment_frequency.interval_unit', 'days')
            ->assertJsonPath('data.loan.repayment_frequency.interval_count', 45);
    }

    public function test_loan_list_exposes_repayment_frequency(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/loans')
            ->assertOk()
            ->assertJsonPath('data.items.0.repayment_frequency.name', 'Monthly')
            ->assertJsonPath('data.items.0.repayment_frequency.interval_unit', 'months')
            ->assertJsonPath('data.items.0.repayment_frequency.interval_count', 1);
    }

    public function test_member_cannot_view_other_members_loan(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $other = Member::factory()->create(['is_active' => true]);
        $otherLoan = $this->createLoan($other);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$otherLoan->id}")
            ->assertForbidden();
    }

    public function test_installments_endpoint_returns_schedule(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $loan = $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$loan->id}/installments")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'items' => [
                        '*' => ['id', 'installment_number', 'due_date', 'installment_amount', 'status'],
                    ],
                ],
            ]);
    }

    public function test_payments_endpoint_returns_empty_when_no_payments(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $loan = $this->createLoan($member);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$loan->id}/payments")
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_member_cannot_view_other_members_installments(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $other = Member::factory()->create(['is_active' => true]);
        $otherLoan = $this->createLoan($other);

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/loans/{$otherLoan->id}/installments")
            ->assertForbidden();
    }

    private function createLoan(Member $member, array $attributes = []): Loan
    {
        $monthly = LoanRepaymentFrequency::firstOrCreate(
            ['interval_unit' => 'months', 'interval_count' => 1],
            ['name' => 'Monthly', 'is_active' => true, 'sort_order' => 10],
        );

        $loan = Loan::create(array_merge([
            'member_id' => $member->id,
            'user_id' => $member->user_id,
            'principal_amount' => '50000.00',
            'annual_interest_rate' => '12.0000',
            'duration_months' => 10,
            'loan_repayment_frequency_id' => $monthly->id,
            'interval_unit' => 'months',
            'interval_count' => 1,
            'installment_amount' => '5279.10',
            'total_interest_amount' => '2791.00',
            'total_payable_amount' => '52791.00',
            'total_paid_amount' => '0.00',
            'outstanding_balance' => '52791.00',
            'disbursement_date' => '2026-05-01',
            'first_due_date' => '2026-06-01',
            'status' => Loan::STATUS_ACTIVE,
        ], $attributes));

        // Create a minimal installment
        LoanInstallment::create([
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
        ]);

        return $loan;
    }
}
