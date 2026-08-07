<?php

namespace Tests\Feature\Membership;

use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\IdCards\IssueService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Guards the "current membership term" display bug: a not-yet-started PENDING
 * renewal term (created by the D-30 renewal pipeline with a term_start of
 * active-term-end + 1 day, i.e. a NEWER term_start) must NEVER be shown as the
 * member's current term. Every DISPLAY path must surface the term currently IN
 * EFFECT — the latest ACTIVE term — and only fall back to the newest term of
 * any status when the member has no active term at all.
 *
 * Scenario mirrors the spec: an ACTIVE term ending 2027-07-16 plus a PENDING
 * renewal running 2027-07-17 → 2028-07-16. "now" is frozen at 2027-06-16 (30
 * days before the active term expires — exactly when the pending renewal row
 * would already exist).
 */
class CurrentActiveTermDisplayTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2027-06-16';

    private const ACTIVE_TERM_END = '2027-07-16';

    private const PENDING_TERM_END = '2028-07-16';

    protected function setUp(): void
    {
        parent::setUp();

        // The /api/v1/* endpoints live on the TENANT route group; the test host
        // (localhost) is a central domain, so skip the tenancy identification
        // guards to let those routes resolve against the already-migrated test
        // tenant DB — the same pattern LegalApiTest uses.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Freeze time so days_remaining is deterministic and the pending
        // renewal row is chronologically plausible (D-30 from active expiry).
        $this->travelTo(Carbon::parse(self::NOW));
    }

    /**
     * @return array{0: User, 1: Member, 2: Membership, 3: ?Membership}
     */
    private function memberWithTerms(bool $withPendingRenewal = true, bool $withActive = true): array
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        $user = User::factory()->create(['is_member' => true]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
        ]);

        $active = null;

        if ($withActive) {
            $active = Membership::factory()->create([
                'member_id' => $member->id,
                'membership_type_id' => $type->id,
                'status' => 'active',
                'term_start' => '2026-07-17',
                'term_end' => self::ACTIVE_TERM_END,
                'grace_expires_at' => Carbon::parse(self::ACTIVE_TERM_END)->addDays(7)->endOfDay(),
                'is_lifetime' => false,
            ]);
        }

        $pending = null;

        if ($withPendingRenewal) {
            // The newest term_start of the three — this is the row the buggy
            // "latest term_start of any status" selector would wrongly pick.
            $pending = Membership::factory()->create([
                'member_id' => $member->id,
                'membership_type_id' => $type->id,
                'renewed_from_membership_id' => $active?->id,
                'status' => 'pending',
                'term_start' => '2027-07-17',
                'term_end' => self::PENDING_TERM_END,
                'grace_expires_at' => Carbon::parse(self::PENDING_TERM_END)->addDays(7)->endOfDay(),
                'is_lifetime' => false,
                'term_generation_source' => 'renewal',
            ]);
        }

        return [$user, $member->fresh(), $active, $pending];
    }

    public function test_relation_selects_active_term_over_newer_pending_renewal(): void
    {
        [, $member, $active, $pending] = $this->memberWithTerms();

        $member->load(['activeMembershipTerm', 'currentMembershipTerm']);

        // activeMembershipTerm = the in-effect (active) term...
        $this->assertNotNull($member->activeMembershipTerm);
        $this->assertSame($active->id, $member->activeMembershipTerm->id);
        $this->assertSame(self::ACTIVE_TERM_END, $member->activeMembershipTerm->term_end->toDateString());

        // ...while the legacy currentMembershipTerm still points at the newest
        // term_start (the pending renewal), proving the two genuinely diverge
        // and that we did not merely re-describe the old behaviour.
        $this->assertSame($pending->id, $member->currentMembershipTerm->id);
        $this->assertSame(self::PENDING_TERM_END, $member->currentMembershipTerm->term_end->toDateString());
    }

    public function test_relation_is_null_without_active_term_and_display_falls_back_to_latest(): void
    {
        // A brand-new member whose ONLY term is a first-time pending membership.
        [, $member, , $pending] = $this->memberWithTerms(withPendingRenewal: true, withActive: false);

        $member->load(['activeMembershipTerm', 'currentMembershipTerm']);

        $this->assertNull($member->activeMembershipTerm);

        // The display fallback (activeMembershipTerm ?? currentMembershipTerm)
        // must still return the pending term — no regression for this case.
        $displayTerm = $member->activeMembershipTerm ?? $member->currentMembershipTerm;
        $this->assertSame($pending->id, $displayTerm->id);
    }

    public function test_term_endpoint_shows_active_term_not_pending_renewal(): void
    {
        [$user, , $active] = $this->memberWithTerms();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current');

        $response->assertOk()
            ->assertJsonPath('data.term.status', 'active')
            ->assertJsonPath('data.term.term_end', self::ACTIVE_TERM_END)
            ->assertJsonPath('data.term.grace_expires_at', fn ($value) => is_string($value) && str_starts_with($value, '2027-07-23'))
            ->assertJsonPath('data.term.next_action', null);

        // Sanity: it is genuinely the active row, not the pending renewal.
        $this->assertSame($active->status, 'active');
    }

    public function test_term_endpoint_falls_back_to_pending_when_no_active_term(): void
    {
        [$user] = $this->memberWithTerms(withPendingRenewal: true, withActive: false);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current');

        // No active term → show the only (pending) term, unchanged behaviour.
        $response->assertOk()
            ->assertJsonPath('data.term.status', 'pending')
            ->assertJsonPath('data.term.term_end', self::PENDING_TERM_END);
    }

    public function test_dashboard_shows_active_term_end_and_days_remaining(): void
    {
        [$user] = $this->memberWithTerms();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard');

        $response->assertOk()
            ->assertJsonPath('data.dashboard.membership.status', 'active')
            ->assertJsonPath('data.dashboard.membership.term_end', self::ACTIVE_TERM_END)
            // 2027-06-16 → 2027-07-16 is 30 days; the pending renewal (2028-07-16)
            // would have produced ~396. Assert via int cast to be encoding-safe.
            ->assertJsonPath('data.dashboard.membership.days_remaining', fn ($value) => (int) $value === 30);
    }

    public function test_profile_validity_reflects_active_term_not_pending_renewal(): void
    {
        [$user] = $this->memberWithTerms();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/profile');

        $response->assertOk()
            ->assertJsonPath('data.profile.member.valid_from', '2026-07-17')
            ->assertJsonPath('data.profile.member.valid_until', self::ACTIVE_TERM_END)
            ->assertJsonPath('data.profile.member.is_lifetime', false);
    }

    public function test_id_card_issuance_bakes_active_term_validity_not_pending_renewal(): void
    {
        // No real render — we only assert the PERSISTED draft columns, which are
        // written by createDraft() before RenderIdCardJob is dispatched.
        Queue::fake();

        IdCardTemplate::factory()->create(['is_default' => true]);

        [, $member, $active, $pending] = $this->memberWithTerms();

        $issue = app(IssueService::class)->regenerateForMember($member);

        // The persisted issue — served verbatim by GET /api/v1/id-cards and
        // /api/v1/me/id-card — must carry the ACTIVE term's validity and link,
        // never the pending renewal's (which would grant an unearned extra year).
        $issue->refresh();
        $this->assertSame(self::ACTIVE_TERM_END, $issue->valid_until->toDateString());
        $this->assertSame('2026-07-17', $issue->valid_from->toDateString());
        $this->assertSame($active->id, $issue->membership_id);
        $this->assertNotSame($pending->id, $issue->membership_id);
        $this->assertNotSame(self::PENDING_TERM_END, $issue->valid_until->toDateString());

        $this->assertDatabaseHas('id_card_issues', [
            'id' => $issue->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'membership_id' => $active->id,
            'valid_until' => self::ACTIVE_TERM_END,
        ]);
    }

    public function test_id_card_issuance_for_lifetime_member_has_null_validity(): void
    {
        Queue::fake();

        IdCardTemplate::factory()->create(['is_default' => true]);

        $type = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => true,
        ]);
        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => '2025-01-01',
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        $issue = app(IssueService::class)->regenerateForMember($member->fresh());

        $issue->refresh();
        $this->assertNull($issue->valid_until);
    }

    public function test_single_active_term_display_is_unchanged(): void
    {
        [$user] = $this->memberWithTerms(withPendingRenewal: false, withActive: true);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current')
            ->assertOk()
            ->assertJsonPath('data.term.status', 'active')
            ->assertJsonPath('data.term.term_end', self::ACTIVE_TERM_END);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.dashboard.membership.term_end', self::ACTIVE_TERM_END);
    }

    public function test_lifetime_member_display_is_unchanged(): void
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => true,
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $user = User::factory()->create(['is_member' => true]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => '2025-01-01',
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/membership/term/current')
            ->assertOk()
            ->assertJsonPath('data.term.is_lifetime', true)
            ->assertJsonPath('data.term.term_end', null);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.dashboard.membership.is_lifetime', true)
            ->assertJsonPath('data.dashboard.membership.term_end', null);
    }
}
