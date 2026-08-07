<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\PaymentMethodSeeder;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The renew endpoint lives in routes/tenant-api.php, wrapped in
        // tenancy identification (InitializeTenancyByNestedHost →
        // InitializeTenancyByDomainOrSubdomain) + PreventAccessFromCentralDomains.
        // On the test host `localhost` no tenant resolves, so the request would
        // die with "Tenant could not be identified on domain localhost". The
        // nested-host wrapper resolves its stancl delegate via app(), precisely
        // so withoutMiddleware([InitializeTenancyByDomainOrSubdomain]) neutralises
        // it (see that middleware's docblock) — the same escape hatch the other
        // tenant-API HTTP-smoke tests use (e.g. Modules/Professionals/ApiApplyTest).
        $this->withoutMiddleware([
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // With tenancy bypassed the request runs in central context, where the
        // payments module is off by default and MembershipType::requiresPayment()
        // would short-circuit false for every type. Turn it on so the PAID path
        // is exercised for paid types; the free-path tests opt out per-type via
        // payment_mode=free (which requiresPayment() honours regardless).
        AppSetting::query()->updateOrCreate(['key' => 'modules.payments'], ['value_bool' => true]);
        Settings::flushCache();
    }

    public function test_member_can_request_renewal_invoice(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 3000,
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        $currentTerm = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
            'is_lifetime' => false,
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');

        $response->assertCreated()
            ->assertJsonPath('data.invoice.invoice_type', 'renewal')
            ->assertJsonPath('data.invoice.status', Invoice::STATUS_ISSUED);

        $invoice = Invoice::query()->firstOrFail();
        $this->assertEquals($currentTerm->id, $invoice->renewal_for_membership_id);
        $this->assertNotNull($invoice->membership_term_id);
        $this->assertEquals($membershipType->default_renewal_charge, $invoice->amount_npr);

        $pendingTerm = Membership::query()
            ->where('renewed_from_membership_id', $currentTerm->id)
            ->where('status', 'pending')
            ->first();

        $this->assertNotNull($pendingTerm);

        $this->assertEquals('awaiting_payment', $request->fresh()->status);

        // Subsequent renew call should return same invoice
        $second = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');
        $second->assertCreated()
            ->assertJsonPath('data.invoice.id', $invoice->id);
    }

    public function test_lifetime_member_cannot_request_renewal(): void
    {
        $this->seed(PaymentMethodSeeder::class);

        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subYear(),
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'LIFETIME_MEMBER');
    }

    public function test_free_renewal_far_from_expiry_is_refused(): void
    {
        // Free type → renewFree() path. Current term still has ~6 months left,
        // well beyond the 30-day renewal window, so the guard must refuse it —
        // otherwise repeated calls would stack future terms and expire a still
        // valid term (the coverage-gap corruption this fix closes).
        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 0,
            'payment_mode' => 'free',
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        $currentTerm = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
            'is_lifetime' => false,
        ]);

        $countBefore = Membership::query()->where('member_id', $member->id)->count();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // No new term was created …
        $this->assertSame(
            $countBefore,
            Membership::query()->where('member_id', $member->id)->count()
        );

        // … and the original term is untouched (still active, not expired).
        $this->assertSame('active', $currentTerm->fresh()->status);
    }

    public function test_free_renewal_within_window_succeeds_then_is_refused_on_repeat(): void
    {
        // Free type → renewFree() path. First call is inside the 30-day window
        // so it renews; the fresh term is then ~a year out, so a second call
        // must be refused — proving the guard both allows the legitimate renewal
        // once and stops unbounded term stacking.
        $membershipType = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 0,
            'payment_mode' => 'free',
        ]);

        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        $currentTerm = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(12)->addDays(15),
            'term_end' => now()->addDays(15),
            'grace_expires_at' => now()->addDays(15)->endOfDay()->addDays(7),
            'is_lifetime' => false,
        ]);

        // First call: within the window → renews.
        $first = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');
        $first->assertCreated()
            ->assertJsonPath('data.renewed', true)
            ->assertJsonPath('data.requires_payment', false);

        // The original term is now expired and exactly one active term remains
        // (the renewal), with two terms total — no gap, no stack.
        $this->assertSame('expired', $currentTerm->fresh()->status);
        $this->assertSame(
            1,
            Membership::query()->where('member_id', $member->id)->where('status', 'active')->count()
        );
        $this->assertSame(2, Membership::query()->where('member_id', $member->id)->count());

        // Second call: the new active term is ~a year out → outside the window →
        // refused, and no third term is stacked.
        $second = $this->actingAs($user, 'sanctum')->postJson('/api/v1/membership/renew');
        $second->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertSame(2, Membership::query()->where('member_id', $member->id)->count());
    }
}
