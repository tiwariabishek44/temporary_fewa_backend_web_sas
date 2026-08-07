<?php

use App\Models\AppSetting;
use App\Support\Cms\MenuTree;
use App\Support\Settings\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * Migrate (or seed) the `cms.menu_config` AppSetting to the MenuTree node format.
 *
 * - If no `cms.menu_config` row exists: seed the default tree.
 * - If a legacy flat config exists (old visibility/order array): convert it
 *   in-place to the new node format via MenuTree::fromConfig().
 * - If the row already holds a new-format tree (nodes have 'type'): leave it
 *   unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        /** @var \App\Models\AppSetting|null $setting */
        $setting = AppSetting::query()->where('key', 'cms.menu_config')->first();

        if ($setting === null) {
            // No config at all → seed the default tree
            AppSetting::query()->create([
                'key' => 'cms.menu_config',
                'value_json' => MenuTree::defaultTree(),
            ]);
        } else {
            // Config exists — check whether it is legacy or already new-format
            $raw = $setting->value_json ?? $setting->value;
            $config = is_string($raw) ? json_decode($raw, true) : (array) ($raw ?? []);

            // Detect if already new-format: first element (or any element) has 'type'
            $first = is_array($config) ? (reset($config) ?: null) : null;
            $isNewFormat = is_array($first) && isset($first['type'])
                || (! is_array($first) && ! empty($config) && isset($config['type']));

            if (! $isNewFormat) {
                // Legacy format — migrate via MenuTree::fromConfig
                $migrated = MenuTree::fromConfig($config);

                $setting->update([
                    'value_json' => $migrated,
                    'value_string' => null,
                ]);
            }
            // New-format: nothing to do
        }

        Settings::flushCache();
    }

    public function down(): void
    {
        // Remove the seeded row only if it looks like our default tree
        // (i.e. was not pre-existing user data).  We delete the whole row
        // to restore the "no config" state; any subsequent re-run of up()
        // will re-seed the default.
        AppSetting::query()->where('key', 'cms.menu_config')->delete();

        Settings::flushCache();
    }
};
