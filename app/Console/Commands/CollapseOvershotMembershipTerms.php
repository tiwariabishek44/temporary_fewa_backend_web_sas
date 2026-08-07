<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Tenant;
use App\Support\Membership\AshadhTermReanchor;
use App\Support\Membership\MembershipTermResolver;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-shot, tenant-scoped repair: COLLAPSE membership terms that a prior round-up
 * re-anchor over-extended by a full Nepali fiscal year (असार मसान्त — end of Ashadh).
 *
 * Why this exists: the earlier `membership:reanchor-terms` rule rounded every term_end
 * UP to the first Ashadh masanta on or after it. For a member who joined just AFTER a
 * masanta, their natural rolling end (term_start + period − 1 day) lands a FEW DAYS PAST
 * the next masanta, so round-up jumped a WHOLE extra fiscal year → a ~2-year ("doubled")
 * term. Confirmed on prod: members with term_start 2026-07-19/21 carry term_end
 * 2028-07-15 when the correct end is 2027-07-16 (the same date the live creation path
 * already produces).
 *
 * The correct end is recomputed from term_start (the source of truth), NEVER from the
 * stored term_end — re-running any reanchor against the corrupted end (2028-07-15, itself
 * a valid masanta) would simply keep it. For each row: rolling end = term_start + period
 * months − 1 day, then align to the Ashadh fiscal line via AshadhTermReanchor::alignToAshadh
 * (round UP by default, with a bounded snap-back that undoes the round-up overshoot).
 *
 * COLLAPSE-ONLY: a row is rewritten iff the recomputed correct end is STRICTLY EARLIER
 * than the stored one. This command can only ever fix an overshoot — it never extends a
 * term. Because the corrected end is itself a masanta, a re-run finds correct == old and
 * changes nothing (idempotent).
 *
 * Scope: ONLY memberships.term_end + memberships.grace_expires_at on rows where
 * status = 'active' AND is_lifetime = false AND term_end IS NOT NULL. Pending/expired/
 * suspended terms, lifetime members, pending renewal terms and renewal invoices are
 * NEVER touched. Overlaps that a term_end change could desync (a pending renewal term or
 * a draft/issued renewal invoice) are REPORTED for human review, not mutated.
 *
 * Usage:
 *   php artisan membership:collapse-overshot-terms --tenant=ncda --dry-run
 *   php artisan membership:collapse-overshot-terms --tenant=ncda
 */
class CollapseOvershotMembershipTerms extends Command
{
    protected $signature = 'membership:collapse-overshot-terms
        {--tenant= : Tenant slug}
        {--dry-run : Report without writing}';

    protected $description = 'Collapse membership terms a prior round-up reanchor over-extended by a full fiscal year (recompute from term_start; collapse-only; idempotent).';

    public function handle(): int
    {
        $tenantOption = (string) $this->option('tenant');

        if ($tenantOption === '') {
            $this->error('--tenant is required (a specific tenant slug; "all" is not supported for this repair).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', $tenantOption)->first();

        if ($tenant === null) {
            $this->error("No tenant matched slug \"{$tenantOption}\".");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        // Mirror ReanchorMembershipTerms exactly: in production tenancy()->initialize
        // swaps the connection to the tenant DB; in the test env the mysql connection
        // already points at the tenant DB (per phpunit.xml DB_DATABASE) and the test
        // wraps it in a transaction — reconnecting via tenancy() would open a fresh PDO
        // outside that transaction and immediately deadlock on every write. Skip the
        // switch in testing.
        $skipSwitch = $this->getLaravel()->environment('testing');
        $needsTenancySwitch = ! $skipSwitch
            && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

        if ($needsTenancySwitch) {
            tenancy()->initialize($tenant);
        }

        try {
            return $this->collapse($tenant->slug, $dryRun);
        } finally {
            if ($needsTenancySwitch) {
                tenancy()->end();
            }
        }
    }

    private function collapse(string $slug, bool $dryRun): int
    {
        $this->line(($dryRun ? '[DRY-RUN] ' : '')."Tenant: {$slug}");

        // Active, non-lifetime rows with a NULL term_end are out of scope but must be
        // reported as skipped (there is no stored end to collapse).
        $skippedNullTermEnd = Membership::query()
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereNull('term_end')
            ->count();

        $memberships = Membership::query()
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereNotNull('term_end')
            ->with('member:id,member_code', 'membershipType:id,period_months')
            ->orderBy('id')
            ->get();

        /** @var list<array{m: Membership, old: CarbonImmutable, new: CarbonImmutable, delta: int}> $changes */
        $changes = [];
        $unchanged = 0;
        $skippedNoPeriod = 0;
        $rows = [];

        foreach ($memberships as $m) {
            $period = (int) ($m->membershipType->period_months ?? 0);

            // Can't recompute a natural end without a positive period → skip (count it).
            if ($period <= 0) {
                $skippedNoPeriod++;

                continue;
            }

            // Recompute the correct end from term_start (the source of truth), NOT from
            // the possibly-corrupted stored term_end. Natural rolling end = term_start +
            // period months − 1 day (addMonths, EXACTLY matching MembershipTermResolver /
            // RenewalService live math); then align to the Ashadh fiscal line — round up,
            // with a bounded snap-back that undoes the round-up overshoot.
            $rollingEnd = CarbonImmutable::parse($m->term_start->toDateString())
                ->addMonths($period)
                ->subDay();
            $correct = AshadhTermReanchor::alignToAshadh($rollingEnd);

            $correctUtc = CarbonImmutable::parse($correct->toDateString(), 'UTC')->startOfDay();
            $oldUtc = CarbonImmutable::parse($m->term_end->toDateString(), 'UTC')->startOfDay();

            // COLLAPSE-ONLY: act iff the correct end is STRICTLY EARLIER than the stored
            // one. This guarantees the command only ever fixes an overshoot and can never
            // lengthen a term. Equal or later (already correct, or a shorter stored term
            // we must not extend) → no change.
            if (! $correctUtc->lessThan($oldUtc)) {
                $unchanged++;

                continue;
            }

            $delta = intdiv($correctUtc->getTimestamp() - $oldUtc->getTimestamp(), 86400);

            $changes[] = ['m' => $m, 'old' => $oldUtc, 'new' => $correctUtc, 'delta' => $delta];
            $rows[] = [
                $m->id,
                $m->member?->member_code ?? "member#{$m->member_id}",
                $oldUtc->toDateString(),
                $correctUtc->toDateString(),
                sprintf('%+d', $delta),
            ];
        }

        // Edge reporting (report-only): overlaps a term_end change could desync.
        $this->reportEdges(array_map(static fn (array $c): int => $c['m']->id, $changes));

        if ($rows !== []) {
            $this->table(['Term ID', 'Member', 'Old term_end', 'New term_end', "\u{0394} days"], $rows);
        }

        $collapsed = count($changes);
        $skipped = $skippedNullTermEnd + $skippedNoPeriod;

        if (! $dryRun && $changes !== []) {
            DB::transaction(function () use ($changes): void {
                foreach ($changes as $c) {
                    /** @var Membership $m */
                    $m = $c['m'];
                    $m->term_end = $c['new'];
                    $m->grace_expires_at = MembershipTermResolver::computeGrace($c['new']);

                    // saveQuietly: persist ONLY term_end + grace_expires_at and skip the
                    // model's updated observers, so no id-card re-issue / member-code /
                    // lifetime-flag side effects fire for a pure term correction.
                    $m->saveQuietly();
                }
            });
        }

        $summary = $dryRun
            ? "{$collapsed} would-collapse, {$unchanged} unchanged, {$skipped} skipped"
            : "{$collapsed} collapsed, {$unchanged} unchanged, {$skipped} skipped";

        $this->info(($dryRun ? '[DRY-RUN] ' : '').$summary);

        return self::SUCCESS;
    }

    /**
     * REPORT ONLY. Count, among the affected (to-be-collapsed) active terms, how many
     * have a pending renewal term or a draft/issued renewal invoice tied to them. These
     * rows are NEVER mutated — the counts flag possible desync for human review.
     *
     * @param  list<int>  $affectedTermIds
     */
    private function reportEdges(array $affectedTermIds): void
    {
        if ($affectedTermIds === []) {
            return;
        }

        // (a) affected active terms that have a pending renewal term pointing back at them.
        $withPendingRenewal = Membership::query()
            ->whereIn('renewed_from_membership_id', $affectedTermIds)
            ->where('status', 'pending')
            ->pluck('renewed_from_membership_id')
            ->unique()
            ->count();

        // (b) affected active terms that have a draft/issued renewal invoice tied to them.
        $withRenewalInvoice = Invoice::query()
            ->whereIn('renewal_for_membership_id', $affectedTermIds)
            ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
            ->pluck('renewal_for_membership_id')
            ->unique()
            ->count();

        if ($withPendingRenewal === 0 && $withRenewalInvoice === 0) {
            return;
        }

        $this->warn(sprintf(
            "\u{26A0} %d affected member(s) have a pending renewal term; %d have a draft/issued renewal invoice — review before/after apply.",
            $withPendingRenewal,
            $withRenewalInvoice,
        ));
    }
}
