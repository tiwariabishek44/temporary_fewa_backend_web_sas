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
 * One-shot, tenant-scoped backfill: re-anchor EXISTING active members' renewal
 * dates to the end of Ashadh (असार मसान्त — the last day of the Nepali fiscal year).
 *
 * Rule ("round up to the Ashadh line, with a bounded snap-back"): each active,
 * non-lifetime term_end is aligned to the Ashadh (BS month 3) month-end via
 * AshadhTermReanchor::alignToAshadh — round UP to the next masanta by default (never
 * shortening a mid-cycle term), applying a small snap-back ONLY when the end sits within
 * the boundary tolerance PAST a masanta. That snap-back is exactly the fix for the
 * earlier "always round up" rule, which pushed a term ending a FEW DAYS PAST a masanta a
 * whole BS year forward — the overshoot that doubled boundary-join terms. Terms already
 * on an Ashadh-end are left unchanged, so re-running is a no-op (idempotent). Because the
 * rule rounds up and only ever snaps back within the tolerance, it can never shorten a
 * term by more than that; a never-shorten backstop (below) refuses any computed date that
 * would shorten the current end by more than 200 days as an impossible-by-construction
 * anomaly.
 *
 * Scope: ONLY memberships.term_end + memberships.grace_expires_at on rows where
 * status = 'active' AND is_lifetime = false AND term_end IS NOT NULL. Pending/expired/
 * suspended terms, lifetime members, pending renewal terms and renewal invoices are
 * NEVER touched. Overlaps that a term_end extension could desync (a pending renewal
 * term or a draft/issued renewal invoice) are REPORTED for human review, not mutated.
 *
 * This command intentionally does NOT flip the tenant's renewal.anchor_policy setting —
 * that is a separate, approved step. The anchor here is built explicitly as ashadh_end
 * so the backfill is correct even before the setting is flipped.
 *
 * Usage:
 *   php artisan membership:reanchor-terms --tenant=ncda --dry-run
 *   php artisan membership:reanchor-terms --tenant=ncda
 */
class ReanchorMembershipTerms extends Command
{
    protected $signature = 'membership:reanchor-terms
        {--tenant= : Tenant slug}
        {--dry-run : Report without writing}';

    protected $description = "Re-anchor existing active members' term_end to the Ashadh fiscal line (round up, with a bounded snap-back that prevents the round-up overshoot which doubled boundary-join terms). Idempotent.";

    public function handle(): int
    {
        $tenantOption = (string) $this->option('tenant');

        if ($tenantOption === '') {
            $this->error('--tenant is required (a specific tenant slug; "all" is not supported for this backfill).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', $tenantOption)->first();

        if ($tenant === null) {
            $this->error("No tenant matched slug \"{$tenantOption}\".");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        // Mirror AccountingBackfillMembershipIncome exactly: in production
        // tenancy()->initialize swaps the connection to the tenant DB; in the test
        // env the mysql connection already points at the tenant DB (per phpunit.xml
        // DB_DATABASE) and the test wraps it in a transaction — reconnecting via
        // tenancy() would open a fresh PDO outside that transaction and immediately
        // deadlock on every write. Skip the switch in testing.
        $skipSwitch = $this->getLaravel()->environment('testing');
        $needsTenancySwitch = ! $skipSwitch
            && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

        if ($needsTenancySwitch) {
            tenancy()->initialize($tenant);
        }

        try {
            return $this->reanchor($tenant->slug, $dryRun);
        } finally {
            if ($needsTenancySwitch) {
                tenancy()->end();
            }
        }
    }

    private function reanchor(string $slug, bool $dryRun): int
    {
        $this->line(($dryRun ? '[DRY-RUN] ' : '')."Tenant: {$slug}");

        // Active, non-lifetime rows with a NULL term_end are out of scope but must be
        // reported as skipped (we can't anchor a term that has no end date).
        $skippedNullTermEnd = Membership::query()
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereNull('term_end')
            ->count();

        $memberships = Membership::query()
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereNotNull('term_end')
            ->with('member:id,member_code')
            ->orderBy('id')
            ->get();

        /** @var list<array{m: Membership, old: CarbonImmutable, new: CarbonImmutable, delta: int}> $changes */
        $changes = [];
        $unchanged = 0;
        $guardSkips = 0;
        $rows = [];

        foreach ($memberships as $m) {
            $old = CarbonImmutable::parse($m->term_end->toDateString(), 'UTC')->startOfDay();
            $new = AshadhTermReanchor::alignToAshadh($m->term_end);
            $newUtc = CarbonImmutable::parse($new->toDateString(), 'UTC')->startOfDay();

            $delta = intdiv($newUtc->getTimestamp() - $old->getTimestamp(), 86400);

            // Never-shorten backstop. alignToAshadh rounds UP to the next fiscal line by
            // default and only ever snaps BACK within BOUNDARY_TOLERANCE_DAYS of a
            // masanta, so a forward move (any distance, up to a full fiscal year) is a
            // legitimate round-up and must NOT be capped, while a shortening can never
            // exceed the tolerance. A computed end that shortens the current one by more
            // than 200 days is therefore impossible by construction — a data anomaly
            // (bad calendar data / corrupted term_end): refuse to write it and warn.
            if ($delta < -200) {
                $guardSkips++;
                $this->warn("  ! Skipped membership #{$m->id}: computed end {$new->toDateString()} shortens current {$old->toDateString()} by {$delta} days (beyond the -200-day sanity floor).");

                continue;
            }

            if ($newUtc->equalTo($old)) {
                $unchanged++;

                continue;
            }

            $changes[] = ['m' => $m, 'old' => $old, 'new' => $newUtc, 'delta' => $delta];
            $rows[] = [
                $m->id,
                $m->member?->member_code ?? "member#{$m->member_id}",
                $old->toDateString(),
                $newUtc->toDateString(),
                sprintf('%+d', $delta),
            ];
        }

        // Edge reporting (report-only): overlaps a term_end extension could desync.
        $this->reportEdges(array_map(static fn (array $c): int => $c['m']->id, $changes));

        if ($rows !== []) {
            $this->table(['Term ID', 'Member', 'Old term_end', 'New term_end', "\u{0394} days"], $rows);
        }

        $changed = count($changes);
        $skipped = $skippedNullTermEnd + $guardSkips;

        if (! $dryRun && $changes !== []) {
            DB::transaction(function () use ($changes): void {
                foreach ($changes as $c) {
                    /** @var Membership $m */
                    $m = $c['m'];
                    $m->term_end = $c['new'];
                    $m->grace_expires_at = MembershipTermResolver::computeGrace($c['new']);

                    // saveQuietly: persist ONLY term_end + grace_expires_at and skip the
                    // model's updated observers, so no id-card re-issue / member-code /
                    // lifetime-flag side effects fire for a pure term extension.
                    $m->saveQuietly();
                }
            });
        }

        $summary = $dryRun
            ? "{$changed} would-change, {$unchanged} already-aligned, {$skipped} skipped"
            : "{$changed} changed, {$unchanged} already-aligned, {$skipped} skipped";

        $this->info(($dryRun ? '[DRY-RUN] ' : '').$summary);

        return self::SUCCESS;
    }

    /**
     * REPORT ONLY. Count, among the affected (to-be-changed) active terms, how many
     * have a pending renewal term or a draft/issued renewal invoice tied to them.
     * These rows are NEVER mutated — the counts flag possible desync for human review.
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
