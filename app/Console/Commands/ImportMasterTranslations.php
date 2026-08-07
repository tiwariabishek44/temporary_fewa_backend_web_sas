<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Language;
use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverlay;
use Illuminate\Console\Command;

/**
 * Seed MASTER (central, scope='master') translation rows from the bundled
 * lang/<locale>/*.php files plus the lang/<locale>.json bag, so the superadmin
 * master terminology editor is pre-populated with the current file baseline.
 *
 * Idempotent: every row is written with updateOrCreate on
 * (scope, locale, group, key), so re-running only touches changed values and is
 * always safe. Bumps the overlay version once at the end so caches recompile.
 *
 * Usage:
 *   php artisan i18n:import-master                 # all active locales, all groups
 *   php artisan i18n:import-master --locale=ne     # one locale
 *   php artisan i18n:import-master --group=common  # one group (across locales)
 */
class ImportMasterTranslations extends Command
{
    protected $signature = 'i18n:import-master
        {--locale= : Restrict to a single locale code (e.g. en, ne). Defaults to every active registry locale.}
        {--group= : Restrict to a single group (e.g. common, nav, or * for the JSON bag). Defaults to all PHP groups + the JSON bag.}
        {--include-identical : Materialize a master row even when its value equals the bundled file value. OFF by default so a pure file import never PINS a string (a pinned identical row would shadow a later lang/* edit when the flag is ON).}';

    protected $description = 'Import master translation rows from the bundled lang/*.php and lang/*.json files (idempotent). By default only persists values that DIFFER from the file; pass --include-identical to force-materialize every string.';

    public function handle(): int
    {
        $locales = $this->resolveLocales();

        if ($locales === []) {
            $this->warn('No locales to import (registry empty and no --locale given). Nothing to do.');

            return self::SUCCESS;
        }

        $groups = $this->resolveGroups();
        $includeIdentical = (bool) $this->option('include-identical');

        $this->info(sprintf(
            'Importing master translations for locales [%s] across %d group(s)%s…',
            implode(', ', $locales),
            count($groups),
            $includeIdentical ? ' (including file-identical values)' : '',
        ));

        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $skipped = 0;

        foreach ($locales as $locale) {
            foreach ($groups as $group) {
                foreach (TranslationCatalog::fileLines($locale, $group) as $key => $fileValue) {
                    // FIX 4: the imported value IS the bundled file value.
                    // Materializing it as a master row PINS it — a later lang/*
                    // edit would then be shadowed by this stale DB row while the
                    // flag is ON. The editors read file baselines directly, so
                    // these identical rows are unnecessary; skip them unless the
                    // operator explicitly opts in with --include-identical.
                    if (! $includeIdentical) {
                        $skipped++;

                        continue;
                    }

                    $row = Translation::query()->firstOrNew([
                        'scope' => Translation::SCOPE_MASTER,
                        'locale' => $locale,
                        'group' => $group,
                        'key' => (string) $key,
                    ]);

                    if (! $row->exists) {
                        $row->value = $fileValue;
                        $row->save();
                        $created++;
                    } elseif ((string) $row->value !== $fileValue) {
                        $row->value = $fileValue;
                        $row->save();
                        $updated++;
                    } else {
                        $unchanged++;
                    }
                }
            }
        }

        // Only bust caches if we actually wrote something.
        if ($created > 0 || $updated > 0) {
            TranslationOverlay::bumpVersion();
        }

        $this->info(sprintf(
            'Done. %d created, %d updated, %d unchanged, %d skipped (identical to file).',
            $created,
            $updated,
            $unchanged,
            $skipped,
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function resolveLocales(): array
    {
        $only = $this->option('locale');

        if (is_string($only) && $only !== '') {
            return [strtolower($only)];
        }

        $active = Language::activeCodes();

        // Registry unseeded → fall back to the two shipped file locales so the
        // command is still useful on a bare checkout.
        return $active !== [] ? $active : ['en', 'ne'];
    }

    /**
     * @return array<int, string>
     */
    private function resolveGroups(): array
    {
        $only = $this->option('group');

        if (is_string($only) && $only !== '') {
            return [$only];
        }

        // All PHP groups plus the JSON bag ('*').
        return array_merge(TranslationCatalog::groups(), [TranslationCatalog::JSON_GROUP]);
    }
}
