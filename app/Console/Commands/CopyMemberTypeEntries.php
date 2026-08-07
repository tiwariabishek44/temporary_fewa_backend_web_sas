<?php

namespace App\Console\Commands;

use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copy the entries of one curated member type into one or more other curated
 * member types within a SINGLE tenant.
 *
 * Use case: an admin populated "General Convention" with a roster and wants the
 * identical roster mirrored into "Provincial Committee", "District Committee",
 * etc. The curated entry UI has no bulk/duplicate path, so this command does it
 * at the data layer.
 *
 * What it does per target type:
 *   - Validates the target is curated and reports field-schema compatibility
 *     (which source value-slugs the target schema does / does not define).
 *   - Duplicates every source `member_type_entries` row, COPYING the photo file
 *     so each copy owns an independent image (deleting one copy never breaks
 *     another, nor the source).
 *   - Forces every copy to publish_status=published, published_at=now,
 *     is_active=true (per the operator's request).
 *
 * Idempotency: each copy stamps `values->_copied_from_entry_id` with the source
 * entry id. On re-run, a target that already has a copy for a given source entry
 * is SKIPPED — safe to run repeatedly, never duplicates, never clobbers edits.
 * The marker key starts with "_" so it is ignored by the schema-driven UI/roster
 * (mirrors the existing `_source_id` convention).
 *
 * Reversal: `--undo` deletes exactly the rows this command created in the target
 * types (those carrying `_copied_from_entry_id`) and their copied photo files.
 *
 * Usage:
 *   # preview, copy from "general-convention" slug into ALL other curated types:
 *   php artisan member-types:copy-entries --tenant=politics --from=general-convention --dry-run
 *
 *   # real run into specific targets (slugs or ids), no prompt:
 *   php artisan member-types:copy-entries --tenant=politics --from=general-convention \
 *       --to=provincial-committee,district-committee,municipality-committee,ward-committee --force
 *
 *   # roll back everything this command created in those targets:
 *   php artisan member-types:copy-entries --tenant=politics --from=general-convention --undo --force
 */
class CopyMemberTypeEntries extends Command
{
    protected $signature = 'member-types:copy-entries
        {--tenant= : Tenant id or slug (required, single tenant only)}
        {--from= : Source member type id or slug (required)}
        {--to= : Comma-separated target member type ids/slugs. Omit to target every OTHER curated type}
        {--undo : Delete entries this command previously created in the target types (rollback)}
        {--dry-run : Report what would change without writing anything}
        {--force : Skip the interactive confirmation prompt}';

    protected $description = 'Copy curated member-type entries from one type into others within a tenant. Idempotent; supports --dry-run and --undo.';

    private const MARKER = '_copied_from_entry_id';

    public function handle(): int
    {
        $tenantOption = trim((string) $this->option('tenant'));
        $fromOption = trim((string) $this->option('from'));

        if ($tenantOption === '' || strtolower($tenantOption) === 'all') {
            $this->error('--tenant is required and must identify a single tenant (id or slug), not "all".');

            return self::FAILURE;
        }

        if ($fromOption === '') {
            $this->error('--from is required (source member type id or slug).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()
            ->where('id', $tenantOption)
            ->orWhere('slug', $tenantOption)
            ->first();

        if (! $tenant) {
            $this->error("Tenant not found: {$tenantOption}");

            return self::FAILURE;
        }

        // Mirror the backfill command: in production tenancy()->initialize swaps
        // the connection to the tenant DB; in testing the connection already
        // points at the tenant DB and is wrapped in a transaction, so skip the
        // switch there.
        $skipSwitch = $this->getLaravel()->environment('testing');
        $needsTenancySwitch = ! $skipSwitch
            && (! tenancy()->initialized || tenant()?->getTenantKey() !== $tenant->getTenantKey());

        if ($needsTenancySwitch) {
            tenancy()->initialize($tenant);
        }

        try {
            return $this->option('undo')
                ? $this->runUndo($tenant, $fromOption)
                : $this->runCopy($tenant, $fromOption);
        } catch (Throwable $e) {
            report($e);
            $this->error('Aborted: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($needsTenancySwitch) {
                tenancy()->end();
            }
        }
    }

    private function runCopy(Tenant $tenant, string $fromOption): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $source = $this->resolveType($fromOption);
        if (! $source) {
            $this->error("Source member type not found: {$fromOption}");
            $this->listCuratedTypes();

            return self::FAILURE;
        }
        if ($source->mode !== MemberType::MODE_CURATED) {
            $this->error("Source member type '{$source->slug}' is not curated (mode={$source->mode}). Only curated types have entries.");

            return self::FAILURE;
        }

        $targets = $this->resolveTargets($source);
        if ($targets->isEmpty()) {
            $this->error('No target member types resolved. Use --to=slug1,slug2 or ensure other curated types exist.');

            return self::FAILURE;
        }

        $sourceEntries = MemberTypeEntry::query()
            ->where('member_type_id', $source->id)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();

        $sourceSlugs = $this->schemaSlugs($source);

        $this->line('');
        $this->info("Tenant: {$tenant->slug}");
        $this->line("Source: [{$source->id}] {$source->slug} — {$sourceEntries->count()} entrie(s)");
        $this->line('Target(s):');

        // Per-target compatibility report (honours "check the fields first").
        foreach ($targets as $target) {
            $targetSlugs = $this->schemaSlugs($target);
            $missing = array_values(array_diff($sourceSlugs, $targetSlugs));
            $compat = $missing === []
                ? 'fields match'
                : 'PARTIAL — target schema lacks: '.implode(', ', $missing).' (those values are copied but will not display)';
            $existing = $this->copiedCount($target->id);
            $this->line("  - [{$target->id}] {$target->slug} | {$compat}".($existing > 0 ? " | {$existing} already copied (will skip)" : ''));
        }

        if ($sourceEntries->isEmpty()) {
            $this->warn('Source has no entries to copy. Nothing to do.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->line('');
            $totalWould = 0;
            foreach ($targets as $target) {
                $would = $sourceEntries->reject(fn (MemberTypeEntry $e) => $this->alreadyCopied($target->id, $e->id))->count();
                $totalWould += $would;
                $this->line("[DRY-RUN] {$target->slug}: would create {$would} (skip ".($sourceEntries->count() - $would).' already copied)');
            }
            $this->info("[DRY-RUN] Total would create: {$totalWould}. No changes written.");

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            if (! $this->confirm("Copy {$sourceEntries->count()} entr(ies) into {$targets->count()} target type(s) as PUBLISHED? This writes to tenant '{$tenant->slug}'.")) {
                $this->warn('Cancelled.');

                return self::SUCCESS;
            }
        }

        $created = 0;
        $skipped = 0;
        $photoFail = 0;
        // Photos are copied to disk BEFORE the owning row is written, and the
        // filesystem is not part of the DB transaction. Track every file we
        // copy this run so a mid-run failure (which rolls the DB back) can
        // reclaim the now-orphaned files instead of leaking them.
        $copiedPhotos = [];

        try {
            DB::transaction(function () use ($targets, $sourceEntries, &$created, &$skipped, &$photoFail, &$copiedPhotos) {
                foreach ($targets as $target) {
                    foreach ($sourceEntries as $entry) {
                        if ($this->alreadyCopied($target->id, $entry->id)) {
                            $skipped++;

                            continue;
                        }

                        $values = is_array($entry->values) ? $entry->values : [];
                        // Re-root the marker to THIS source entry, overwriting any
                        // inherited marker when copying from a type that was itself
                        // a copy target — chained copies re-root, they never chain.
                        $values[self::MARKER] = $entry->id;

                        $newPhotoPath = null;
                        if ($entry->photo_path) {
                            try {
                                $newPhotoPath = $this->copyPhoto($entry->photo_path, $target->id);
                                $copiedPhotos[] = $newPhotoPath;
                            } catch (Throwable $e) {
                                $photoFail++;
                                $this->warn("  photo copy failed for source entry {$entry->id} → {$target->slug}: {$e->getMessage()} (entry created without photo)");
                            }
                        }

                        MemberTypeEntry::create([
                            'member_type_id' => $target->id,
                            'values' => $values,
                            'photo_path' => $newPhotoPath,
                            // photo_file_id intentionally left null: it tracks a future
                            // file-registry id that does not transfer across a raw copy.
                            // Copies are standalone roster rows: we intentionally do
                            // NOT carry member_id, so one Member is never linked to an
                            // entry in every committee at once.
                            'member_id' => null,
                            'order_index' => $entry->order_index,
                            'publish_status' => MemberTypeEntry::STATUS_PUBLISHED,
                            'published_at' => now(),
                            'is_active' => true,
                            'created_by' => null,
                            'updated_by' => null,
                        ]);

                        $created++;
                    }

                    $this->line("  {$target->slug}: done");
                }
            });
        } catch (Throwable $e) {
            // DB writes rolled back; reclaim any photo files copied before the
            // failure so a partial run leaves neither rows nor orphaned files.
            foreach ($copiedPhotos as $path) {
                try {
                    Storage::disk('public')->delete($path);
                } catch (Throwable) {
                    // best-effort cleanup; original error is rethrown below
                }
            }

            throw $e;
        }

        $this->info("Done. Created {$created}, skipped {$skipped} (already copied)".($photoFail > 0 ? ", {$photoFail} photo copy failure(s)" : '').'.');

        return self::SUCCESS;
    }

    private function runUndo(Tenant $tenant, string $fromOption): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $source = $this->resolveType($fromOption);
        if (! $source) {
            $this->error("Source member type not found: {$fromOption}");
            $this->listCuratedTypes();

            return self::FAILURE;
        }

        // Undo resolves targets the same way as copy: with --to it is scoped to
        // those types; WITHOUT --to it sweeps EVERY other active curated type.
        // The marker is per-source (not per copy-batch), so an unscoped undo
        // removes copies from any earlier wider run too — pass --to to scope it.
        $targets = $this->resolveTargets($source);
        if ($targets->isEmpty()) {
            $this->error('No target member types resolved for undo.');

            return self::FAILURE;
        }

        $this->info("Tenant: {$tenant->slug} — UNDO (removing entries this command created)");

        $toDelete = MemberTypeEntry::query()
            ->whereIn('member_type_id', $targets->pluck('id'))
            ->whereNotNull('values->'.self::MARKER)
            ->get();

        foreach ($targets as $target) {
            $count = $toDelete->where('member_type_id', $target->id)->count();
            $this->line("  {$target->slug}: {$count} copied entr(ies)".($dryRun ? ' would be deleted' : ' will be deleted'));
        }

        if ($toDelete->isEmpty()) {
            $this->warn('Nothing to undo.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("[DRY-RUN] Would delete {$toDelete->count()} entr(ies). No changes written.");

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            if (! $this->confirm("Delete {$toDelete->count()} copied entr(ies) (and their photo files) from tenant '{$tenant->slug}'?")) {
                $this->warn('Cancelled.');

                return self::SUCCESS;
            }
        }

        $deleted = 0;
        foreach ($toDelete as $entry) {
            if ($entry->photo_path) {
                try {
                    Storage::disk('public')->delete($entry->photo_path);
                } catch (Throwable $e) {
                    $this->warn("  could not delete photo {$entry->photo_path}: {$e->getMessage()}");
                }
            }
            $entry->delete();
            $deleted++;
        }

        $this->info("Undo done. Deleted {$deleted} entr(ies).");

        return self::SUCCESS;
    }

    /**
     * Copy a photo file within the (tenant-scoped) public disk to a fresh path
     * under the target type's folder, returning the new relative path.
     */
    private function copyPhoto(string $sourcePath, int $targetTypeId): string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($sourcePath)) {
            throw new \RuntimeException("source photo missing on disk: {$sourcePath}");
        }

        $ext = pathinfo($sourcePath, PATHINFO_EXTENSION);
        $name = Str::uuid()->toString().($ext !== '' ? '.'.$ext : '');
        $newPath = 'member-type-entries/'.$targetTypeId.'/'.$name;

        if (! $disk->copy($sourcePath, $newPath)) {
            throw new \RuntimeException("disk copy returned false: {$sourcePath} -> {$newPath}");
        }

        return $newPath;
    }

    /**
     * Print all curated member types (id, slug, name, entry count) so the
     * operator can discover the exact --from / --to values to pass.
     */
    private function listCuratedTypes(): void
    {
        $types = MemberType::query()
            ->where('mode', MemberType::MODE_CURATED)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get(['id', 'slug', 'name_en', 'is_active']);

        if ($types->isEmpty()) {
            $this->warn('  (no curated member types exist in this tenant)');

            return;
        }

        $this->line('Available curated member types in this tenant:');
        foreach ($types as $type) {
            $count = MemberTypeEntry::query()->where('member_type_id', $type->id)->count();
            $flag = $type->is_active ? '' : ' [inactive]';
            $this->line("  - id={$type->id}  slug={$type->slug}  ({$count} entries){$flag}  — {$type->name_en}");
        }
    }

    private function resolveType(string $idOrSlug): ?MemberType
    {
        return MemberType::query()
            ->where('id', $idOrSlug)
            ->orWhere('slug', $idOrSlug)
            ->first();
    }

    /**
     * @return Collection<int, MemberType>
     */
    private function resolveTargets(MemberType $source): Collection
    {
        $toOption = trim((string) $this->option('to'));

        if ($toOption === '') {
            // Default: every OTHER active curated type.
            return MemberType::query()
                ->where('mode', MemberType::MODE_CURATED)
                ->where('is_active', true)
                ->where('id', '!=', $source->id)
                ->orderBy('order_index')
                ->orderBy('id')
                ->get();
        }

        $tokens = collect(explode(',', $toOption))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->values();

        $resolved = collect();
        foreach ($tokens as $token) {
            $type = $this->resolveType($token);
            if (! $type) {
                $this->warn("Target not found, skipping: {$token}");

                continue;
            }
            if ($type->id === $source->id) {
                $this->warn("Target equals source, skipping: {$token}");

                continue;
            }
            if ($type->mode !== MemberType::MODE_CURATED) {
                $this->warn("Target '{$type->slug}' is not curated, skipping.");

                continue;
            }
            $resolved->push($type);
        }

        return $resolved->unique('id')->values();
    }

    /**
     * Slugs declared in a member type's field_schema.
     *
     * @return list<string>
     */
    private function schemaSlugs(MemberType $type): array
    {
        $schema = is_array($type->field_schema) ? $type->field_schema : [];

        return collect($schema)
            ->pluck('slug')
            ->filter()
            ->map(fn ($s) => (string) $s)
            ->values()
            ->all();
    }

    private function alreadyCopied(int $targetTypeId, int $sourceEntryId): bool
    {
        return MemberTypeEntry::query()
            ->where('member_type_id', $targetTypeId)
            ->where('values->'.self::MARKER, $sourceEntryId)
            ->exists();
    }

    private function copiedCount(int $targetTypeId): int
    {
        return MemberTypeEntry::query()
            ->where('member_type_id', $targetTypeId)
            ->whereNotNull('values->'.self::MARKER)
            ->count();
    }
}
