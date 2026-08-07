<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * READ-ONLY audit of fr_payments.slip_file_id provenance.
 *
 * Why this exists: on the currently-deployed code, POST
 * /api/v1/fundraiser/donations/{reference_no}/slip/guest is public and resolves
 * slip_file_id with a bare File::findOrFail(), behind a donor_email guard that
 * is skipped by omitting the field. So an unauthenticated caller can already
 * point a fundraiser payment at ANY file row in a tenant — a member document,
 * an ADR medical report, an accounting receipt.
 *
 * PrivateFileDownloadController now refuses those references, so the guard alone
 * closes the read. This command answers the separate question the guard cannot:
 * did anyone actually do it, and is there data to repair?
 *
 * It writes NOTHING. Deliberately: a blind migration nulling slip_file_id would
 * be destructive and hard to reverse, and would also wipe legitimate legacy
 * rows. Run this first, read the output, then decide.
 *
 * What it flags, and why it is NOT "whatever the guard refuses". Writing the
 * predicate as the negation of the guard makes the audit inherit every blind
 * spot the guard has — and that is exactly what happened: the first version
 * mirrored a guard that gated the collection allowlist on only one arm of a
 * ternary, so a matched-owner file in a FOREIGN collection (the case the guard
 * wrongly SERVED) fell through both branches and was reported CLEAN. An audit
 * that agrees with the code it audits proves nothing.
 *
 * So the predicate below asks an independent question — DOES THE PROVENANCE OF
 * THIS SLIP HOLD? — with two dimensions checked separately:
 *   - collection: a fundraiser slip must be labelled `fundraiser_slip`.
 *     Anything else means a foreign file was bound as a slip.
 *   - owner: the file's owner must be the donor, or absent (pre-2026_06_28
 *     rows have no owner recorded; that alone is not suspicious).
 * A row failing EITHER dimension is reported, whatever the guard does with it.
 *
 * Exit codes (so it can gate a deploy):
 *   0 — every slip file is in the allowed collection and either owned by the
 *       donor or owner-less (benign legacy rows are counted and reported)
 *   1 — at least one row whose provenance does not hold. Read the `reason`:
 *       a foreign collection is a file that was never a slip (planted, or
 *       self-bound by the donor); an owner mismatch is somebody else's file.
 *       Neither is served by the current guard — the exit code means "there is
 *       data to look at", not "there is an active leak".
 */
class AuditFundraiserSlipProvenance extends Command
{
    protected $signature = 'fundraiser:audit-slip-provenance
        {--tenant= : Restrict to one tenant slug (default: every tenant)}
        {--sample=20 : Max example rows to print per tenant per category}
        {--json : Emit machine-readable JSON instead of tables}';

    protected $description = 'Read-only: report fr_payments whose slip file has a disallowed collection or an owner that does not match the donor.';

    /**
     * Must mirror PrivateFileDownloadController::SLIP_COLLECTIONS.
     * If they ever diverge this audit stops describing the running guard.
     */
    private const ALLOWED_COLLECTIONS = ['fundraiser_slip'];

    public function handle(): int
    {
        $slug = $this->option('tenant');

        $tenants = $slug
            ? Tenant::where('slug', $slug)->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->error($slug ? "Tenant '{$slug}' not found." : 'No tenants found.');

            return self::FAILURE;
        }

        $report = [];
        $dangerousTotal = 0;

        $failedTenants = [];

        foreach ($tenants as $tenant) {
            $result = null;

            // Isolate per tenant. A fleet run touches every tenant database, and
            // one unreachable/half-migrated tenant must not abort the audit for
            // the other twenty-seven — a partial report with the failures named
            // is strictly more useful than a stack trace and no data. Same
            // pattern as App\Console\Commands\PurgeExpiredTenants.
            try {
                $tenant->run(function () use (&$result): void {
                    $result = $this->auditCurrentTenant();
                });
            } catch (\Throwable $e) {
                $failedTenants[$tenant->slug] = $e->getMessage();
                $this->error("  ✗ {$tenant->slug}: {$e->getMessage()}");

                continue;
            }

            if ($result === null) {
                continue;
            }

            $report[$tenant->slug] = $result;
            $dangerousTotal += count($result['dangerous']);
        }

        // A tenant that could not be audited is NOT a clean tenant. Exiting 0
        // with an unread database would let this gate a deploy on evidence it
        // never gathered.
        $exit = ($dangerousTotal > 0 || $failedTenants !== []) ? self::FAILURE : self::SUCCESS;

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'dangerous_total' => $dangerousTotal,
                'allowed_collections' => self::ALLOWED_COLLECTIONS,
                'failed_tenants' => $failedTenants,
                'tenants' => $report,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $exit;
        }

        $this->renderHuman($report, $dangerousTotal, $failedTenants);

        return $exit;
    }

    /**
     * @return array{total:int, dangerous:array<int,array<string,mixed>>, benign_legacy:int, dangling:array<int,array<string,mixed>>}
     */
    private function auditCurrentTenant(): array
    {
        // Every payment that names a file, with the file and the donation it
        // belongs to. LEFT JOIN on files so a dangling reference is visible
        // rather than silently dropped.
        $rows = DB::table('fr_payments as p')
            ->join('fr_donations as d', 'd.id', '=', 'p.fr_donation_id')
            ->leftJoin('files as f', 'f.id', '=', 'p.slip_file_id')
            ->whereNotNull('p.slip_file_id')
            ->select([
                'p.id as payment_id',
                'p.status as payment_status',
                'p.slip_file_id',
                'p.slip_path',
                'd.id as donation_id',
                'd.reference_no',
                'd.user_id as donation_user_id',
                'f.id as file_id',
                'f.collection',
                'f.scope',
                'f.owner_user_id as file_owner_user_id',
            ])
            ->orderBy('p.id')
            ->get();

        $dangerous = [];
        $dangling = [];
        $benignLegacy = 0;

        foreach ($rows as $row) {
            if ($row->file_id === null) {
                // Referenced file row no longer exists. Not a read risk (the
                // resolver needs a File), but it means a reviewer sees a broken
                // slip, so it is worth surfacing.
                $dangling[] = $this->shape($row, 'referenced file row does not exist');

                continue;
            }

            $fileOwner = $row->file_owner_user_id === null ? null : (int) $row->file_owner_user_id;
            $donationOwner = $row->donation_user_id === null ? null : (int) $row->donation_user_id;

            // The two dimensions are evaluated INDEPENDENTLY and a row failing
            // either is reported. Nesting them — "if the owner is null, check
            // the collection; otherwise check the owner" — is what let a
            // matched-owner file in a foreign collection escape both arms and be
            // reported clean. That is the single most dangerous shape here: it
            // is the one an ordinary member can produce for themselves, and
            // before the collection gate covered both arms it was SERVED.
            $reasons = [];

            if (! in_array($row->collection, self::ALLOWED_COLLECTIONS, true)) {
                $reasons[] = "disallowed collection '".($row->collection ?? 'NULL')."'"
                    .($fileOwner === null
                        ? ' with a null file owner'
                        : ($fileOwner === $donationOwner
                            ? ' (owner MATCHES the donor — a member-supplied file that was never a slip)'
                            : ''));
            }

            // A null file owner is absent provenance, not wrong provenance:
            // owner_user_id only exists from 2026_06_28_120000 and was never
            // backfilled for these rows, so it cannot be compared to anything.
            if ($fileOwner !== null && $fileOwner !== $donationOwner) {
                $reasons[] = "file owner {$fileOwner} does not match donor ".($donationOwner ?? 'NULL');
            }

            if ($reasons !== []) {
                $dangerous[] = $this->shape($row, implode('; ', $reasons));

                continue;
            }

            if ($fileOwner === null) {
                // Legitimate pre-2026_06_28 slip, or a guest web slip: allowed
                // collection, no owner to compare. The reviewer is allowed to
                // open these; nothing to do. Counted so a production run can
                // quantify how much the null-owner tolerance is actually
                // carrying before anyone proposes removing it.
                $benignLegacy++;
            }
        }

        return [
            'total' => $rows->count(),
            'dangerous' => $dangerous,
            'benign_legacy' => $benignLegacy,
            'dangling' => $dangling,
        ];
    }

    /** @return array<string,mixed> */
    private function shape(object $row, string $reason): array
    {
        return [
            'payment_id' => (int) $row->payment_id,
            'payment_status' => $row->payment_status,
            'donation_id' => (int) $row->donation_id,
            'reference_no' => $row->reference_no,
            'donation_user_id' => $row->donation_user_id,
            'file_id' => $row->slip_file_id,
            'collection' => $row->collection,
            'scope' => $row->scope,
            'file_owner_user_id' => $row->file_owner_user_id,
            'slip_path' => $row->slip_path,
            'reason' => $reason,
        ];
    }

    /**
     * @param  array<string,array<string,mixed>>  $report
     * @param  array<string,string>  $failedTenants
     */
    private function renderHuman(array $report, int $dangerousTotal, array $failedTenants = []): void
    {
        $sample = max(1, (int) $this->option('sample'));

        foreach ($report as $slug => $data) {
            $this->newLine();
            $this->line("<options=bold>Tenant: {$slug}</>");
            $this->line(sprintf(
                '  payments with a slip file: %d | benign legacy (null owner, allowed collection): %d | dangling: %d | DANGEROUS: %d',
                $data['total'],
                $data['benign_legacy'],
                count($data['dangling']),
                count($data['dangerous']),
            ));

            foreach (['dangerous' => 'DANGEROUS', 'dangling' => 'Dangling'] as $key => $label) {
                if ($data[$key] === []) {
                    continue;
                }

                $this->newLine();
                $this->line("  {$label} rows (showing up to {$sample}):");
                $this->table(
                    ['payment', 'donation', 'ref', 'donor', 'file', 'collection', 'file owner', 'reason'],
                    array_map(fn (array $r) => [
                        $r['payment_id'],
                        $r['donation_id'],
                        $r['reference_no'],
                        $r['donation_user_id'] ?? 'NULL',
                        $r['file_id'],
                        $r['collection'] ?? 'NULL',
                        $r['file_owner_user_id'] ?? 'NULL',
                        $r['reason'],
                    ], array_slice($data[$key], 0, $sample)),
                );
            }
        }

        $this->newLine();

        if ($failedTenants !== []) {
            $this->error('NOT AUDITED: '.count($failedTenants).' tenant(s) could not be read — '
                .implode(', ', array_keys($failedTenants)).'. Their rows are unknown, not clean.');
        }

        if ($dangerousTotal === 0) {
            if ($failedTenants === []) {
                $this->info('No dangerous rows. The download guard is sufficient; no data repair needed.');
            }

            return;
        }

        $this->error("ACTION REQUIRED: {$dangerousTotal} dangerous row(s) found across all tenants.");
        $this->line('These references are already refused by PrivateFileDownloadController, so nothing is exposed TODAY.');
        $this->line('A foreign collection means a file that was never a slip got bound to a payment — check the reason column');
        $this->line('for "owner MATCHES the donor", which is the shape a member can produce for themselves.');
        $this->line('Decide with the owner whether to null slip_file_id/slip_path on them. This command writes nothing.');
    }
}
