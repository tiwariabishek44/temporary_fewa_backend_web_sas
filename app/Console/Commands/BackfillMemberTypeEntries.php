<?php

namespace App\Console\Commands;

use App\Models\BoardMember;
use App\Models\FoundingMember;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\Tenant;
use Database\Seeders\MemberTypeSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * One-shot data-migration command: backfills the legacy curated
 * `board_members` + `founding_members` tables into the new
 * `member_type_entries` table, under the curated `board` / `founding`
 * member types.
 *
 * Idempotency: each created entry stamps `values->_source_id` with the legacy
 * row id. On re-run, an entry that already exists for a given (member_type_id,
 * _source_id) pair is SKIPPED (never updated, never duplicated) — so the
 * command is safe to run repeatedly and will never clobber edits made to an
 * already-migrated entry.
 *
 * The legacy tables are NOT modified or dropped here; a later wave removes them.
 *
 * Usage:
 *   php artisan member-types:backfill --tenant=ncda
 *   php artisan member-types:backfill --tenant=all
 *   php artisan member-types:backfill --tenant=ncda --dry-run
 */
class BackfillMemberTypeEntries extends Command
{
    protected $signature = 'member-types:backfill
        {--tenant= : Tenant id or slug, or "all"}
        {--dry-run : Report counts without writing anything}';

    protected $description = 'Backfill legacy board_members / founding_members into member_type_entries. Idempotent.';

    /**
     * Map of member-type slug → the legacy model class + the value-slug → source
     * column projection used to build the `values` JSON. Founding deliberately
     * omits role_title_* (the founding type has no such fields).
     *
     * @var array<string, array{model: class-string, map: array<string, string>}>
     */
    private const SOURCES = [
        'board' => [
            'model' => BoardMember::class,
            'map' => [
                'name_en' => 'full_name_en',
                'name_ne' => 'full_name_ne',
                'role_title_en' => 'role_title_en',
                'role_title_ne' => 'role_title_ne',
                'bio_en' => 'bio_en',
                'bio_ne' => 'bio_ne',
            ],
        ],
        'founding' => [
            'model' => FoundingMember::class,
            'map' => [
                'name_en' => 'full_name_en',
                'name_ne' => 'full_name_ne',
                'bio_en' => 'bio_en',
                'bio_ne' => 'bio_ne',
            ],
        ],
    ];

    public function handle(): int
    {
        $tenantOption = (string) $this->option('tenant');

        if ($tenantOption === '') {
            $this->error('--tenant is required (id, slug, or "all").');

            return self::FAILURE;
        }

        $tenants = $this->resolveTenants($tenantOption);

        if ($tenants->isEmpty()) {
            $this->error('No tenant matched the provided id/slug.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $grand = [
            'board' => ['source' => 0, 'migrated' => 0, 'skipped' => 0],
            'founding' => ['source' => 0, 'migrated' => 0, 'skipped' => 0],
        ];
        $errored = [];

        foreach ($tenants as $tenant) {
            $this->line("Tenant: {$tenant->slug}");

            // In production, tenancy()->initialize swaps the connection to the
            // tenant DB. In the test env the mysql connection already points at
            // the tenant DB (per phpunit.xml) and the test wraps it in a
            // transaction — reconnecting via tenancy() would open a fresh PDO
            // outside that transaction and deadlock on every write. Skip the
            // switch in testing (mirrors AccountingBackfillMembershipIncome).
            $skipSwitch = $this->getLaravel()->environment('testing');
            $needsTenancySwitch = ! $skipSwitch
                && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

            if ($needsTenancySwitch) {
                tenancy()->initialize($tenant);
            }

            try {
                $report = $this->backfillTenant($dryRun);

                foreach (['board', 'founding'] as $slug) {
                    $r = $report[$slug];
                    $verb = $dryRun ? 'would-migrate' : 'migrated';
                    $this->line(
                        "  {$slug}: {$r['migrated']} {$verb} / {$r['skipped']} skipped ({$r['source']} source rows)"
                    );

                    $grand[$slug]['source'] += $r['source'];
                    $grand[$slug]['migrated'] += $r['migrated'];
                    $grand[$slug]['skipped'] += $r['skipped'];
                }
            } catch (Throwable $e) {
                // Don't abort the whole run on one tenant's failure — log and continue.
                $errored[] = $tenant->slug;
                $this->error("  ! {$tenant->slug} errored: {$e->getMessage()}");
                report($e);
            } finally {
                if ($needsTenancySwitch) {
                    tenancy()->end();
                }
            }
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info(
            "{$prefix}Done. board: {$grand['board']['migrated']} migrated / {$grand['board']['skipped']} skipped, ".
            "founding: {$grand['founding']['migrated']} migrated / {$grand['founding']['skipped']} skipped."
        );

        if ($errored !== []) {
            $this->warn('Tenants that errored (skipped, not aborted): '.implode(', ', $errored));
        }

        return self::SUCCESS;
    }

    /**
     * Backfill the CURRENT tenant context (no tenancy switching here — the
     * caller is responsible for that). Extracted as a public method so it can be
     * unit-tested directly against the test tenant DB.
     *
     * @return array<string, array{source: int, migrated: int, skipped: int}>
     */
    public function backfillTenant(bool $dryRun): array
    {
        // Dry-run performs ZERO writes — not even ensuring the types exist —
        // so it is purely a reporting pass. The real run seeds the curated
        // types (idempotent updateOrCreate) before mapping rows.
        if (! $dryRun) {
            (new MemberTypeSeeder)->run();
        }

        $report = [];

        foreach (self::SOURCES as $slug => $config) {
            $report[$slug] = $this->backfillType($slug, $config['model'], $config['map'], $dryRun);
        }

        return $report;
    }

    /**
     * @param  class-string  $modelClass
     * @param  array<string, string>  $map  value-slug => legacy column
     * @return array{source: int, migrated: int, skipped: int}
     */
    private function backfillType(string $typeSlug, string $modelClass, array $map, bool $dryRun): array
    {
        $sourceCount = $modelClass::query()->count();
        $migrated = 0;
        $skipped = 0;

        // In dry-run the type may not exist (we never seed); report would-create
        // for every source row and write nothing.
        $type = $dryRun
            ? MemberType::query()->where('slug', $typeSlug)->first()
            : MemberType::query()->where('slug', $typeSlug)->firstOrFail();

        $modelClass::query()->orderBy('id')->each(function ($row) use (
            $type,
            $map,
            $dryRun,
            &$migrated,
            &$skipped
        ) {
            if ($dryRun) {
                // No type / no writes — count what we WOULD create. We still
                // honour idempotency against any pre-existing entries so the
                // dry-run report matches a subsequent real run.
                if ($type !== null && $this->entryExists($type->id, $row->id)) {
                    $skipped++;

                    return;
                }

                $migrated++;

                return;
            }

            if ($this->entryExists($type->id, $row->id)) {
                $skipped++;

                return;
            }

            $values = [];
            foreach ($map as $valueSlug => $column) {
                $values[$valueSlug] = $row->{$column};
            }
            $values['_source_id'] = $row->id;

            MemberTypeEntry::create([
                'member_type_id' => $type->id,
                'values' => $values,
                // board_members / founding_members have photo_path only — no
                // photo_file_id column exists on the legacy tables, so it is
                // left null (the destination column is nullable).
                'photo_path' => $row->photo_path,
                'order_index' => $row->order_index ?? 0,
                'publish_status' => $row->publish_status,
                'published_at' => $row->published_at,
                'is_active' => $row->is_active,
                'created_by' => $row->created_by,
                'updated_by' => $row->updated_by,
            ]);

            $migrated++;
        });

        return [
            'source' => $sourceCount,
            'migrated' => $migrated,
            'skipped' => $skipped,
        ];
    }

    /**
     * Idempotency check: does an entry already exist for this (type, source id)?
     */
    private function entryExists(int $memberTypeId, int $sourceId): bool
    {
        return MemberTypeEntry::query()
            ->where('member_type_id', $memberTypeId)
            ->where('values->_source_id', $sourceId)
            ->exists();
    }

    /**
     * @return Collection<int, Tenant>
     */
    private function resolveTenants(string $option): Collection
    {
        if (strtolower($option) === 'all') {
            return Tenant::query()->get();
        }

        return Tenant::query()
            ->where('id', $option)
            ->orWhere('slug', $option)
            ->get();
    }
}
