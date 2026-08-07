<?php

namespace Tests\Unit\Membership;

use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RenewalService;
use App\Support\Settings\Settings;
use Database\Seeders\PaymentMethodSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fee-split coverage: a brand-new member pays the per-type registration_fee for
 * their first term (it REPLACES the first renewal fee), while every renewal keeps
 * charging default_renewal_charge.
 */
class RegistrationFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_approval'], ['value_bool' => true]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.require_documents'], ['value_bool' => false]);
        Settings::flushCache();
    }

    public function test_registration_fee_falls_back_to_renewal_charge_when_null(): void
    {
        $type = MembershipType::factory()->make([
            'default_renewal_charge' => 2000,
            'registration_fee' => null,
        ]);

        $this->assertSame(2000.0, $type->registrationFee());

        $type->registration_fee = 500;
        $this->assertSame(500.0, $type->registrationFee());
    }

    public function test_new_member_application_invoice_uses_registration_fee(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 2000,
            'registration_fee' => 500,
            'auto_approve' => false,
        ]);

        $user = User::factory()->create(['is_member' => false, 'phone' => '9800000100']);

        $request = app(MembershipApplicationService::class)->createApplication(
            user: $user,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
        );

        $invoice = Invoice::query()->where('membership_request_id', $request->id)->firstOrFail();

        // First term charges the registration fee, NOT the renewal charge.
        $this->assertEquals(500, $invoice->amount_npr);
        $this->assertSame('initial', $invoice->invoice_type);
        // Single line: the registration fee replaces (does not stack on) the renewal fee.
        $this->assertSame(1, Invoice::query()->where('membership_request_id', $request->id)->count());
    }

    public function test_renewal_invoice_uses_renewal_charge_not_registration_fee(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $type = MembershipType::factory()->create([
            'is_active' => true,
            'is_lifetime' => false,
            'period_months' => 12,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 2000,
            'registration_fee' => 500,
        ]);

        $user = User::factory()->create(['is_member' => true, 'phone' => '9800000101']);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
            'is_lifetime' => false,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $invoice = app(RenewalService::class)->issueRenewal($member->fresh());

        // Renewals charge the renewal fee (2000), never the registration fee (500).
        $this->assertEquals(2000, $invoice->amount_npr);
        $this->assertSame('renewal', $invoice->invoice_type);
    }
}
