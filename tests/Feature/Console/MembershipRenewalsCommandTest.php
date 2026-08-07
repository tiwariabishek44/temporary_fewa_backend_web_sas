<?php

namespace Tests\Feature\Console;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use Database\Seeders\AppSettingsSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MembershipRenewalsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_issues_renewal_invoices_for_due_memberships(): void
    {
        $this->seed([AppSettingsSeeder::class, PaymentMethodSeeder::class]);

        Carbon::setTestNow('2025-01-01 08:00:00');

        $membershipType = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 3200,
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
        ]);

        $termEnd = now()->addDays(30);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subYear(),
            'term_end' => $termEnd,
            'grace_expires_at' => $termEnd->copy()->endOfDay()->addDays(7),
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $this->artisan('membership:run-renewals')
            ->assertExitCode(0);

        $this->assertDatabaseHas('invoices', [
            'invoice_type' => 'renewal',
            'amount_npr' => $membershipType->default_renewal_charge,
        ]);
    }
}
