<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the 5 platform language slots into the CENTRAL registry:
 *   en (default, active) → ne (active) → ko (active) → 2 reserved (inactive).
 *
 * Idempotent (updateOrCreate on `code`) and safe to re-run. Enforces exactly
 * one is_default=true. The reserved rows are inactive placeholders the
 * superadmin can repurpose in P2 without an ALTER.
 */
class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        $languages = [
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'is_default' => true, 'sort' => 1],
            ['code' => 'ne', 'name' => 'Nepali', 'native_name' => 'नेपाली', 'is_active' => true, 'is_default' => false, 'sort' => 2],
            ['code' => 'ko', 'name' => 'Korean', 'native_name' => '한국어', 'is_active' => true, 'is_default' => false, 'sort' => 3],
            ['code' => 'res1', 'name' => 'Reserved Slot 4', 'native_name' => 'Reserved Slot 4', 'is_active' => false, 'is_default' => false, 'sort' => 4],
            ['code' => 'res2', 'name' => 'Reserved Slot 5', 'native_name' => 'Reserved Slot 5', 'is_active' => false, 'is_default' => false, 'sort' => 5],
        ];

        DB::connection('central')->transaction(function () use ($languages) {
            foreach ($languages as $attributes) {
                Language::query()->updateOrCreate(
                    ['code' => $attributes['code']],
                    $attributes,
                );
            }

            // Guarantee exactly one default: clear any stray defaults, then set 'en'.
            Language::query()->where('code', '!=', 'en')->where('is_default', true)->update(['is_default' => false]);
            Language::query()->where('code', 'en')->update(['is_default' => true]);
        });

        // Those two are query-builder updates (no model events), so the memoized
        // default can be stale for the rest of this process — which matters when
        // the seeder runs inside a provisioning request/command that then reads a
        // localized() value.
        Language::flushDefaultMemo();
    }
}
