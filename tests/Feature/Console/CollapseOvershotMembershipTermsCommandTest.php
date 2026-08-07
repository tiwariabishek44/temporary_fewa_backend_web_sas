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
 * Feature coverage for `membership:collapse-overshot-terms`, the one-shot repair for
 * terms a prior round-up reanchor over-extended by a full fiscal year. The pure date
 * math (round-up-to-the-fiscal-line with a bounded snap-back) is unit-tested in
 * Tests\Unit\Support\Membership\AlignToAshadhTest; this suite exercises the DB-facing
 * behaviour: recompute-from-term_start, collapse-only (never extend), scope, dry-run vs
 * apply, idempotency, and the report-only edges.
 *
 * BS→AD anchors used (from the shared calendar): BS 2084 Ashadh-end = 2027-07-16
 * (32-day), BS 2085 Ashadh-end = 2028-07-15 (31-day). The canonical prod bug: a member
 * with term_start 2026-07-19 and a 12-month type has natural end 2027-07-18, which
 * round-up pushed to 2028-07-15; the correct (and live-creation-path) end is 2027-07-16.
 *
 * Seeding uses withoutEvents() so the Membership model's created/updated observers
 * (member-code issuance, auto ID-card issuance, lifetime sync) don't fire while we plant
 * fixtures — we are testing the command, not onboarding.
 */
class CollapseOvershotMembershipTermsCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function type(int $periodMonths): MembershipType
    {
        return MembershipType::withoutEvents(fn (): MembershipType => MembershipType::factory()->create([
            'period_months' => $periodMonths,
        ]));
    }

    private function membership(array $attrs): Membership
    {
        return Membership::withoutEvents(function () use ($attrs): Membership {
            $base = [
                'member_id' => Member::factory(),
                'membership_type_id' => MembershipType::factory()->state(['period_months' => 12]),
                'term_start' => '2026-07-19',
                'is_lifetime' => false,
                'status' => 'active',
                'term_generation_source' => 'test',
            ];

            return Membership::factory()->create(array_merge($base, $attrs));
        });
    }

    public function test_collapses_an_overshot_term_to_the_fiscal_line(): void
    {
        $this->createTestTenant('collapse-apply');
        $type = $this->type(12);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
            'grace_expires_at' => '2028-07-23 23:59:59',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-apply'])
            ->expectsOutputToContain('1 collapsed, 0 unchanged, 0 skipped')
            ->assertExitCode(0);

        $fresh = $m->fresh();
        // Natural end 2026-07-19 + 12mo − 1d = 2027-07-18 → snaps back to 2027-07-16.
        $this->assertSame('2027-07-16', $fresh->term_end->toDateString());
        // Grace = term_end end-of-day + 7 default grace days → 2027-07-23.
        $this->assertSame('2027-07-23', $fresh->grace_expires_at->toDateString());
    }

    public function test_a_correctly_dated_term_is_left_unchanged(): void
    {
        $this->createTestTenant('collapse-ok');
        $type = $this->type(12);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-22',
            'term_end' => '2027-07-16',
            'grace_expires_at' => '2027-07-23 23:59:59',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-ok'])
            ->expectsOutputToContain('0 collapsed, 1 unchanged, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2027-07-16', $m->fresh()->term_end->toDateString());
    }

    public function test_a_member_whose_natural_end_rounds_up_is_not_collapsed(): void
    {
        // ANTI-REGRESSION: a member whose natural end lands WELL INSIDE a cycle aligns by
        // ROUNDING UP (not snapping back), so its correct end is the LATER masanta. When
        // the stored end already equals that, alignToAshadh must not manufacture a spurious
        // collapse — only genuine full-year doublings collapse.
        $this->createTestTenant('collapse-roundup');
        $type = $this->type(12);
        // term_start 2026-11-01 → rolling end 2027-10-31 → align rounds up to 2028-07-15.
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-11-01',
            'term_end' => '2028-07-15',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-roundup'])
            ->expectsOutputToContain('0 collapsed, 1 unchanged, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2028-07-15', $m->fresh()->term_end->toDateString());
    }

    public function test_it_never_extends_a_term_that_is_shorter_than_the_correct_end(): void
    {
        // term_start 2026-07-19 recomputes to 2027-07-16, but the stored end is EARLIER
        // (2027-01-01). Collapse-only must leave it alone — this command never lengthens.
        $this->createTestTenant('collapse-noext');
        $type = $this->type(12);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2027-01-01',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-noext'])
            ->expectsOutputToContain('0 collapsed, 1 unchanged, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2027-01-01', $m->fresh()->term_end->toDateString());
    }

    public function test_dry_run_reports_but_writes_nothing(): void
    {
        $this->createTestTenant('collapse-dry');
        $type = $this->type(12);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
        ]);

        $this->artisan('membership:collapse-overshot-terms', [
            '--tenant' => 'collapse-dry',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('1 would-collapse, 0 unchanged, 0 skipped')
            ->assertExitCode(0);

        $this->assertSame('2028-07-15', $m->fresh()->term_end->toDateString());
    }

    public function test_rerun_after_collapse_is_a_noop(): void
    {
        $this->createTestTenant('collapse-idem');
        $type = $this->type(12);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-idem'])
            ->expectsOutputToContain('1 collapsed, 0 unchanged, 0 skipped')
            ->assertExitCode(0);
        $this->assertSame('2027-07-16', $m->fresh()->term_end->toDateString());

        // Second run: the corrected end is already on the fiscal line → nothing to do.
        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-idem'])
            ->expectsOutputToContain('0 collapsed, 1 unchanged, 0 skipped')
            ->assertExitCode(0);
        $this->assertSame('2027-07-16', $m->fresh()->term_end->toDateString());
    }

    public function test_lifetime_pending_and_expired_rows_are_never_touched(): void
    {
        $this->createTestTenant('collapse-scope');
        $type = $this->type(12);

        $lifetime = Membership::withoutEvents(fn () => Membership::factory()->lifetime()->create([
            'member_id' => Member::factory(),
            'membership_type_id' => $type->id,
            'term_generation_source' => 'test',
        ]));
        $pending = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
            'status' => 'pending',
        ]);
        $expired = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
            'status' => 'expired',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-scope'])
            // Lifetime, pending and expired rows are outside the active-scope query.
            ->expectsOutputToContain('0 collapsed, 0 unchanged, 0 skipped')
            ->assertExitCode(0);

        $this->assertNull($lifetime->fresh()->term_end);
        $this->assertSame('2028-07-15', $pending->fresh()->term_end->toDateString());
        $this->assertSame('2028-07-15', $expired->fresh()->term_end->toDateString());
    }

    public function test_a_zero_period_type_is_skipped_not_collapsed(): void
    {
        $this->createTestTenant('collapse-noperiod');
        $type = $this->type(0);
        $m = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
        ]);

        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'collapse-noperiod'])
            ->expectsOutputToContain('0 collapsed, 0 unchanged, 1 skipped')
            ->assertExitCode(0);

        $this->assertSame('2028-07-15', $m->fresh()->term_end->toDateString());
    }

    public function test_reports_pending_renewal_and_renewal_invoice_edges_without_mutating_them(): void
    {
        $this->createTestTenant('collapse-edge');
        $type = $this->type(12);
        $active = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2026-07-19',
            'term_end' => '2028-07-15',
        ]);

        // (a) a pending renewal term pointing back at the active (to-be-collapsed) term.
        $pendingRenewal = $this->membership([
            'membership_type_id' => $type->id,
            'term_start' => '2027-07-19',
            'term_end' => '2029-07-15',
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
            'reference_no' => 'INV-COLLAPSE-EDGE-'.uniqid(),
        ]);

        // Artisan::call so we inspect the un-wrapped BufferedOutput (the PendingCommand
        // harness wraps at ~80 cols and would split the phrase).
        $exit = Artisan::call('membership:collapse-overshot-terms', ['--tenant' => 'collapse-edge', '--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('1 affected member(s) have a pending renewal term', $output);
        $this->assertStringContainsString('1 have a draft/issued renewal invoice', $output);

        // The edges are REPORT-ONLY: neither the pending term nor the invoice moved.
        $this->assertSame('2029-07-15', $pendingRenewal->fresh()->term_end->toDateString());
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);
    }

    public function test_command_requires_tenant_option(): void
    {
        $this->artisan('membership:collapse-overshot-terms')->assertExitCode(1);
    }

    public function test_command_handles_unknown_tenant_slug(): void
    {
        $this->artisan('membership:collapse-overshot-terms', ['--tenant' => 'no-such-slug'])
            ->assertExitCode(1);
    }
}
