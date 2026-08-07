<?php

namespace App\Support\Modules;

use App\Models\Plan;
use Illuminate\Support\Facades\DB;

class TranslatePlanVocabulary
{
    /** Old 9-key → list of fine-grained keys, derived from manifest plan_capability. */
    public static function buildReverseMap(): array
    {
        $map = [];
        foreach (ModuleRegistry::all() as $module) {
            if ($module->planCapability === null) continue;
            $map[$module->planCapability][] = $module->key;
        }
        return $map;
    }

    public static function run(): array
    {
        $reverseMap = self::buildReverseMap();
        $stats = ['migrated' => 0, 'skipped_already_new' => 0];

        Plan::all()->each(function (Plan $plan) use ($reverseMap, &$stats) {
            $current = $plan->included_modules ?? [];

            // Detect: does this plan already use new vocabulary?
            $isOldVocabulary = collect($current)->some(fn ($k) => array_key_exists($k, $reverseMap));
            if (! $isOldVocabulary) {
                $stats['skipped_already_new']++;
                return;
            }

            // Don't double-translate: check for existing backup
            if (DB::connection('central')->table('plan_migration_backup')->where('plan_id', $plan->id)->exists()) {
                $stats['skipped_already_new']++;
                return;
            }

            DB::connection('central')->table('plan_migration_backup')->insert([
                'plan_id' => $plan->id,
                'original_included_modules' => json_encode($current),
                'migrated_at' => now(),
            ]);

            $newKeys = collect($current)
                ->flatMap(fn ($oldKey) => $reverseMap[$oldKey] ?? [$oldKey])
                ->unique()->values()->all();

            $plan->update(['included_modules' => $newKeys]);
            $stats['migrated']++;
        });

        return $stats;
    }
}
