<?php

namespace Tests\Feature\Console;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Feature coverage for `membership:reanchor-terms`, the one-shot end-of-Ashadh
 * backfill. The pure date rule is unit-tested in
 * Tests\Unit\Support\Membership\AshadhTermReanchorTest; this suite exercises the
 * DB-facing behaviour: row selection, dry-run vs apply, the transaction write,
 * idempotency, and the report-only pending-renewal / renewal-invoice edges.
 *
 * BS→AD anchors used (from the shared calendar): BS 2082 Ashadh-end = 2025-07-15
 * (31-day), BS 2083 Ashadh-end = 2026-07-16 (32-day).
 *
 * Seeding is done with withoutEvents() so the Membership model's created/updated
 * observers (member-code issuance, auto ID-card issuance, lifetime sync) don't
 * fire while we plant fixtures — we are testing the command, not onboarding.
 */
class ReanchorMembershipTermsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function membership(array $attrs): Membership
    {
        return Membership::withoutEvents(function () use ($attrs): Membership {
            $base = [
                'member_id' => Member::factory(),
                'membership_type_id' => MembershipType::factory(),
                'term_start' => '2024-07-16',
                'is_lifetime' => false,
                'status' => 'active',
                'term_generation_source' => 'test',
            ];

            return Membership::factory()->create(array_merge($base, $attrs));
        });
    }

    public function test_dry_run_reports_but_does_not_change_term_end(): void
    {
        $this->createTestTenant('reanc-dry');
        $m = $this->membership(['term_end' => '2025-05-01']);

        $this->artisan('membership:reanchor-terms', [
            '--tenant' => 'reanc-dry',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('1 would-change, 0 already-aligned, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2025-05-01', $m->fresh()->term_end->toDateString());
    }

    public function test_apply_moves_active_term_end_to_first_ashadh_end_on_or_after(): void
    {
        $this->createTestTenant('reanc-apply');
        $m = $this->membership(['term_end' => '2025-05-01']);

        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-apply'])
            ->expectsOutputToContain('1 changed, 0 already-aligned, 0 skipped')
            ->assertExitCode(0);

        $fresh = $m->fresh();
        // First Ashadh-end on or after 2025-05-01 = 2025-07-15 (BS 2082, 31-day).
        $this->assertSame('2025-07-15', $fresh->term_end->toDateString());
        // Grace = term_end end-of-day + 7 default grace days → 2025-07-22.
        $this->assertSame('2025-07-22', $fresh->grace_expires_at->toDateString());
    }

    public function test_term_already_on_ashadh_end_is_left_unchanged_and_rerun_is_noop(): void
    {
        $this->createTestTenant('reanc-idem');
        $m = $this->membership(['term_end' => '2025-07-15', 'grace_expires_at' => '2025-07-22 23:59:59']);

        // First apply: already aligned, nothing changes.
        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-idem'])
            ->expectsOutputToContain('0 changed, 1 already-aligned, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2025-07-15', $m->fresh()->term_end->toDateString());

        // Re-run after a real change would still be a no-op — plant a moved row,
        // apply once, then apply again and assert the second run changes nothing.
        $moved = $this->membership(['term_end' => '2025-05-01']);
        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-idem'])->assertExitCode(0);
        $this->assertSame('2025-07-15', $moved->fresh()->term_end->toDateString());

        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-idem'])
            ->expectsOutputToContain('0 changed, 2 already-aligned, 0 skipped')
            ->assertExitCode(0);
    }

    public function test_lifetime_pending_and_expired_rows_are_never_touched(): void
    {
        $this->createTestTenant('reanc-scope');

        $lifetime = Membership::withoutEvents(fn () => Membership::factory()->lifetime()->create([
            'member_id' => Member::factory(),
            'membership_type_id' => MembershipType::factory(),
            'term_generation_source' => 'test',
        ]));
        $pending = $this->membership(['term_end' => '2025-05-01', 'status' => 'pending']);
        $expired = $this->membership(['term_end' => '2025-05-01', 'status' => 'expired']);
        $nullEnd = $this->membership(['term_end' => null, 'status' => 'active']);

        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-scope'])
            // Only the null-term_end active row is counted as skipped; lifetime,
            // pending and expired rows are outside the query entirely.
            ->expectsOutputToContain('0 changed, 0 already-aligned, 1 skipped')
            ->assertExitCode(0);

        $this->assertNull($lifetime->fresh()->term_end);
        $this->assertSame('2025-05-01', $pending->fresh()->term_end->toDateString());
        $this->assertSame('2025-05-01', $expired->fresh()->term_end->toDateString());
        $this->assertNull($nullEnd->fresh()->term_end);
    }

    public function test_reports_pending_renewal_and_renewal_invoice_edges_without_mutating_them(): void
    {
        $this->createTestTenant('reanc-edge');
        $active = $this->membership(['term_end' => '2025-05-01']);

        // (a) a pending renewal term pointing back at the active term.
        $pendingRenewal = $this->membership([
            'term_end' => '2026-05-01',
            'status' => 'pending',
            'renewed_from_membership_id' => $active->id,
        ]);

        // (b) a draft/issued renewal invoice tied to the active term.
        $request = MembershipRequest::factory()->create();
        $invoice = Invoice::create([
            'membership_request_id' => $request->id,
            'member_id' => $active->member_id,
            'renewal_for_membership_id' => $active->id,
            'amount_npr' => 500,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'renewal',
            'issued_at' => now(),
            'reference_no' => 'INV-EDGE-'.uniqid(),
        ]);

        // Use Artisan::call so we inspect the un-wrapped BufferedOutput (the
        // PendingCommand harness wraps at ~80 cols and would split the phrase).
        $exit = Artisan::call('membership:reanchor-terms', ['--tenant' => 'reanc-edge', '--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('1 affected member(s) have a pending renewal term', $output);
        $this->assertStringContainsString('1 have a draft/issued renewal invoice', $output);

        // The edges are REPORT-ONLY: neither the pending term nor the invoice moved.
        $this->assertSame('2026-05-01', $pendingRenewal->fresh()->term_end->toDateString());
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);
    }

    public function test_hardened_reanchor_snaps_an_overshoot_end_back_not_a_full_year_forward(): void
    {
        // Regression guard for the doubling footgun: a stored term_end sitting a few days
        // PAST a masanta must snap BACK to that masanta (2027-07-16), not leap a whole
        // fiscal year forward to 2028-07-15 the way the old always-round-up rule did.
        $this->createTestTenant('reanc-harden');
        $m = $this->membership(['term_end' => '2027-07-18']);

        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-harden'])
            ->expectsOutputToContain('1 changed, 0 already-aligned, 0 skipped')
            ->assertExitCode(0);

        $fresh = $m->fresh();
        $this->assertSame('2027-07-16', $fresh->term_end->toDateString());
        $this->assertNotSame('2028-07-15', $fresh->term_end->toDateString());
        // Grace tracks the corrected end: 2027-07-16 end-of-day + 7 → 2027-07-23.
        $this->assertSame('2027-07-23', $fresh->grace_expires_at->toDateString());
    }

    public function test_hardened_reanchor_rounds_up_a_mid_cycle_end_and_never_shortens_it(): void
    {
        // ANTI-REGRESSION for the pure-nearest over-shorten bug: a legit mid-cycle
        // term_end well past a masanta (2026-10-15, 91 days past 2026-07-16) must ROUND
        // UP to the next fiscal line (2027-07-16) — NOT be snapped backward to 2026-07-16,
        // which would silently truncate an active member's paid-for term.
        $this->createTestTenant('reanc-midcycle');
        $m = $this->membership(['term_end' => '2026-10-15']);

        $this->artisan('membership:reanchor-terms', ['--tenant' => 'reanc-midcycle'])
            ->expectsOutputToContain('1 changed, 0 already-aligned, 0 skipped')
            ->assertExitCode(0);

        $fresh = $m->fresh();
        $this->assertSame('2027-07-16', $fresh->term_end->toDateString());
        $this->assertNotSame('2026-07-16', $fresh->term_end->toDateString());
    }

    public function test_command_requires_tenant_option(): void
    {
        $this->artisan('membership:reanchor-terms')->assertExitCode(1);
    }

    public function test_command_handles_unknown_tenant_slug(): void
    {
        $this->artisan('membership:reanchor-terms', ['--tenant' => 'no-such-slug'])
            ->assertExitCode(1);
    }
}
