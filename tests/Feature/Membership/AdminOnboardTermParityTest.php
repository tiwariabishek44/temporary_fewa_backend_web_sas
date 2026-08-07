<?php

namespace Tests\Feature\Membership;

use App\Models\AdminUser;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Services\Membership\AdminOnboardService;
use App\Services\Membership\MembershipOnboardingService;
use App\Support\Calendar\RenewalAnchor;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Parity coverage between the two "create a member's first membership term"
 * doors:
 *   - the public applicant path (MembershipOnboardingService::handle)
 *   - the admin manual-add path (AdminOnboardService::onboard)
 *
 * Before this fix, AdminOnboardService trusted a raw admin-typed term_end and
 * never set grace_expires_at at all — the two paths could disagree on a term
 * for the exact same membership type. Both now go through the shared
 * App\Support\Membership\MembershipTermResolver, which wraps the same
 * RenewalAnchor logic MembershipOnboardingService already used.
 */
class AdminOnboardTermParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_onboard_term_end_matches_legacy_rolling_math(): void
    {
        // Default policy is 'rolling' — no AppSetting row needed.
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '81',
            'period_months' => 12,
        ]);

        $admin = AdminUser::factory()->create();
        $termStart = '2026-01-10';

        $member = app(AdminOnboardService::class)->onboard(
            userData: ['name' => 'Rolling Admin', 'email' => 'rolling-admin@example.com', 'phone' => '9800000081'],
            membershipTypeId: $membershipType->id,
            termStatus: 'active',
            termStart: $termStart,
            documents: [],
            adminUser: $admin,
            skipDocuments: true,
        );

        $membership = $member->currentMembershipTerm;
        $this->assertNotNull($membership);

        $expectedTermEnd = Carbon::parse($termStart)->addMonths(12)->subDay();
        $this->assertSame($expectedTermEnd->toDateString(), $membership->term_end->toDateString());

        // Parity fix: grace_expires_at is now populated (previously always null
        // for the admin-manual-add path). Compare at second precision — the
        // `grace_expires_at` column is a MySQL TIMESTAMP (no fractional
        // seconds), so a freshly-computed Carbon::endOfDay() (which carries
        // microseconds) never round-trips byte-for-byte through storage.
        $this->assertNotNull($membership->grace_expires_at);
        $expectedGrace = $expectedTermEnd->copy()->endOfDay()->addDays(Settings::getInt('renewal.grace_days', 7));
        $this->assertSame($expectedGrace->format('Y-m-d H:i:s'), $membership->grace_expires_at->format('Y-m-d H:i:s'));
    }

    public function test_admin_onboard_term_end_matches_public_applicant_path_under_fixed_anchor_policy(): void
    {
        // Configure a fixed (non-rolling) anchor so BOTH paths exercise the
        // RenewalAnchor::resolveTermEnd() branch, not just the legacy math —
        // this is the strongest form of the parity guarantee: same
        // membership type, same term_start day, same computed term_end.
        RenewalAnchor::save(RenewalAnchor::POLICY_AD_NEW_YEAR, null, null);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '82',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        // --- Surface A: public applicant path ---
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);
        $publicMembership = app(MembershipOnboardingService::class)->handle($request->fresh(), AdminUser::factory()->create());
        $this->assertNotNull($publicMembership);

        // --- Surface B: admin manual-add path, term_start pinned to "today"
        // (same day MembershipOnboardingService::handle() used above) ---
        $admin = AdminUser::factory()->create();
        $memberB = app(AdminOnboardService::class)->onboard(
            userData: ['name' => 'Anchor Admin', 'email' => 'anchor-admin@example.com', 'phone' => '9800000082'],
            membershipTypeId: $membershipType->id,
            termStatus: 'active',
            termStart: now()->toDateString(),
            documents: [],
            adminUser: $admin,
            skipDocuments: true,
        );
        $adminMembership = $memberB->currentMembershipTerm;
        $this->assertNotNull($adminMembership);

        $this->assertNotNull($publicMembership->term_end);
        $this->assertNotNull($adminMembership->term_end);
        $this->assertTrue(
            $publicMembership->term_end->equalTo($adminMembership->term_end),
            "public term_end ({$publicMembership->term_end}) must equal admin term_end ({$adminMembership->term_end})"
        );

        $this->assertNotNull($publicMembership->grace_expires_at);
        $this->assertNotNull($adminMembership->grace_expires_at);
        $this->assertTrue($publicMembership->grace_expires_at->equalTo($adminMembership->grace_expires_at));
    }

    public function test_admin_onboard_lifetime_type_has_no_term_end_or_grace(): void
    {
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '83',
            'is_lifetime' => true,
            'period_months' => 0,
        ]);

        $admin = AdminUser::factory()->create();
        $member = app(AdminOnboardService::class)->onboard(
            userData: ['name' => 'Lifetime Admin', 'email' => 'lifetime-admin@example.com', 'phone' => '9800000083'],
            membershipTypeId: $membershipType->id,
            termStatus: 'active',
            termStart: now()->toDateString(),
            documents: [],
            adminUser: $admin,
            skipDocuments: true,
        );

        $membership = $member->currentMembershipTerm;
        $this->assertNotNull($membership);

        $this->assertNull($membership->term_end);
        $this->assertNull($membership->grace_expires_at);
        $this->assertTrue((bool) $membership->is_lifetime);
    }
}
