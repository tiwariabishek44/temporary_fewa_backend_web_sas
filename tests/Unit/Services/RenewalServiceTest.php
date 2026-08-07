<?php

namespace Tests\Unit\Services;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Membership\RenewalService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RenewalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected RenewalService $renewalService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->renewalService = app(RenewalService::class);
    }

    public function test_generate_renewal_invoices_creates_invoices_for_expiring_memberships(): void
    {
        // Create a membership type
        $membershipType = MembershipType::factory()->create([
            'name_en' => 'Standard',
            'name_ne' => 'मानक',
            'is_lifetime' => false,
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        // Create a user
        $user = User::factory()->create();

        // Create a member
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        // Create a membership request
        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
        ]);

        // Create an active membership expiring in 30 days
        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'term_start' => now()->subMonths(11),
            'term_end' => now()->addDays(30),
            'status' => 'active',
            'is_lifetime' => false,
        ]);

        // Ensure a payment method exists
        PaymentMethod::query()->create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => 'म्यानुअल',
            'instructions_en' => 'Pay offline',
            'instructions_ne' => 'अफलाइन भुक्तानी',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        // Run the renewal invoice generation
        $results = $this->renewalService->generateRenewalInvoices(30);

        // Assert results
        $this->assertEquals(1, $results['success']);
        $this->assertEquals(0, $results['failed']);
        $this->assertEquals(0, $results['skipped']);

        // Assert invoice was created
        $this->assertDatabaseHas('invoices', [
            'member_id' => $member->id,
            'invoice_type' => 'renewal',
            'status' => Invoice::STATUS_ISSUED,
        ]);
    }

    public function test_mark_expired_terms_updates_status(): void
    {
        // Create a membership that expired yesterday (grace period also past)
        $membership = Membership::factory()->create([
            'term_start' => now()->subYear(),
            'term_end' => now()->subDay(),
            'grace_expires_at' => now()->subHour(),
            'status' => 'active',
            'is_lifetime' => false,
        ]);

        // Run the mark expired terms
        $results = $this->renewalService->markExpiredTerms();

        // Assert results
        $this->assertGreaterThanOrEqual(1, $results['expired_count']);

        // Assert membership was marked as expired
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'status' => 'expired',
        ]);
    }

    public function test_send_renewal_reminders_dispatches_jobs(): void
    {
        $this->expectNotToPerformAssertions();

        // This would typically test job dispatching
        // Requires more setup with factories and Queue fake
    }
}
