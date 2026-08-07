<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Address;
use App\Models\Member;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill the new `addresses` table from a tenant's LEGACY free-text address
 * fields (spec §9), so members who registered before global address capture still
 * have an address the new surfaces (picker, CSV, You-page) can read.
 *
 * Source of the free text — post-PR #289:
 *   permanent ← custom_field_values['permanent_address']
 *   temporary ← custom_field_values['temporary_address']   (the legacy `user_address`
 *               free text was PROMOTED into this custom field by #289 itself)
 *
 * Each created row is deliberately UNSTRUCTURED:
 *
 *     country_code  = 'NP'
 *     address_line1 = <the old free text>
 *     formatted     = <the old free text>       (verbatim — NOT re-formatted)
 *     everything else NULL
 *
 * WHY NOT PARSE THE FREE TEXT INTO district ids: it is unreliable, and a wrong
 * guess would silently mis-place a real member on the district choropleth. An
 * address with a null province_id is HONEST about being unstructured; admins see
 * these and upgrade them on next edit. Unstructured is honest; wrong is not.
 *
 * Properties:
 *   - IDEMPOTENT. A member who already has an Address of a kind is skipped, so a
 *     re-run never duplicates and never clobbers a structured address entered
 *     since the last run.
 *   - LOSSLESS. Legacy custom-field values are left exactly in place.
 *   - --dry-run reports what WOULD be written and touches nothing.
 *
 *   php artisan address:backfill --tenant=rolpali-sewa --dry-run
 *   php artisan address:backfill --tenant=rolpali-sewa
 */
class BackfillAddressesCommand extends Command
{
    protected $signature = 'address:backfill
        {--tenant= : Tenant id or slug to backfill (runs in that tenant DB); omit to run on the current connection}
        {--dry-run : Report what would be written without creating any rows}';

    protected $description = 'Backfill the addresses table from legacy free-text permanent/temporary address custom fields (unstructured, NP, idempotent).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $identifier = trim((string) $this->option('tenant'));

        if ($identifier === '') {
            $summary = $this->backfill($dryRun);
            $this->report($summary, $dryRun, 'the current connection');

            return self::SUCCESS;
        }

        $tenant = Tenant::query()
            ->where('id', $identifier)
            ->orWhere('slug', $identifier)
            ->first();

        if (! $tenant) {
            $this->error("Tenant not found: {$identifier}");

            return self::FAILURE;
        }

        /** @var array{scanned: int, created: array<string, int>, skipped: int} $summary */
        $summary = $tenant->run(fn (): array => $this->backfill($dryRun));

        $this->report($summary, $dryRun, "tenant \"{$identifier}\"");

        return self::SUCCESS;
    }

    /**
     * Core, connection-agnostic backfill. Runs against whatever DB connection is
     * current (the tenant's, inside $tenant->run(); or the default one for tests).
     *
     * @return array{scanned: int, created: array<string, int>, skipped: int}
     */
    private function backfill(bool $dryRun): array
    {
        $created = [Address::KIND_PERMANENT => 0, Address::KIND_TEMPORARY => 0];
        $scanned = 0;
        $skipped = 0;

        // Only members with a request carrying the legacy custom fields have any
        // source text; the eager loads keep this to a handful of queries.
        Member::query()
            ->with(['addresses', 'latestMembershipRequest'])
            ->whereHas('latestMembershipRequest')
            ->chunkById(200, function ($members) use (&$created, &$scanned, &$skipped, $dryRun): void {
                foreach ($members as $member) {
                    $scanned++;
                    $custom = $member->latestMembershipRequest?->custom_field_values;
                    $custom = is_array($custom) ? $custom : [];

                    foreach (self::SOURCE_MAP as $kind => $sourceCode) {
                        $text = $this->freeText($custom[$sourceCode] ?? null);

                        if ($text === null) {
                            continue;
                        }

                        // Idempotent + non-destructive: never touch a member who
                        // already has an address of this kind (structured or not).
                        if ($member->addresses->contains('kind', $kind)) {
                            $skipped++;

                            continue;
                        }

                        if (! $dryRun) {
                            $this->createUnstructured($member, $kind, $text);
                        }

                        $created[$kind]++;
                    }
                }
            });

        return ['scanned' => $scanned, 'created' => $created, 'skipped' => $skipped];
    }

    /** kind => the custom_field_values code its legacy free text lives under (post-#289). */
    private const SOURCE_MAP = [
        Address::KIND_PERMANENT => 'permanent_address',
        Address::KIND_TEMPORARY => 'temporary_address',
    ];

    /** A usable free-text line, or null for anything blank / non-scalar. */
    private function freeText(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function createUnstructured(Member $member, string $kind, string $text): void
    {
        DB::transaction(function () use ($member, $kind, $text): void {
            $member->addresses()->create([
                'kind' => $kind,
                'country_code' => Address::NEPAL,
                'address_line1' => $text,
                'formatted' => $text,
            ]);
        });
    }

    /**
     * @param  array{scanned: int, created: array<string, int>, skipped: int}  $summary
     */
    private function report(array $summary, bool $dryRun, string $where): void
    {
        $verb = $dryRun ? 'Would create' : 'Created';

        $this->info(sprintf(
            '%s on %s: scanned %d member(s). %s %d permanent + %d temporary address row(s). Skipped %d already-populated.',
            $dryRun ? '[DRY RUN]' : 'Backfill',
            $where,
            $summary['scanned'],
            $verb,
            $summary['created'][Address::KIND_PERMANENT],
            $summary['created'][Address::KIND_TEMPORARY],
            $summary['skipped'],
        ));
    }
}
