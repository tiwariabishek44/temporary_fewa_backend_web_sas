<?php

namespace Database\Seeders;

use App\Models\PriceTier;
use Illuminate\Database\Seeder;

/**
 * The FIXED five trade tiers. Same five names as the existing `price_item_tiers`
 * enum, so the vocabulary is consistent across the codebase.
 *
 * Idempotent. `PriceTier` guards these rows against deletion and against a `key`
 * rename, so this seeder is the only writer of the set.
 *
 * NOTE: 2026_07_14_150400 also upserts these five rows, because it has to write
 * an MRP price row during a fresh-tenant migration — long before any seeder
 * runs. Both writers are keyed on `key`, so they converge.
 */
class PriceTierSeeder extends Seeder
{
    /** @var list<array{key: string, label: string, sort_order: int}> */
    public const TIERS = [
        ['key' => PriceTier::KEY_STOCKIST, 'label' => 'Stockist', 'sort_order' => 1],
        ['key' => PriceTier::KEY_DISTRIBUTOR, 'label' => 'Distributor', 'sort_order' => 2],
        ['key' => PriceTier::KEY_WHOLESALE, 'label' => 'Wholesale', 'sort_order' => 3],
        ['key' => PriceTier::KEY_RETAIL, 'label' => 'Retail', 'sort_order' => 4],
        ['key' => PriceTier::KEY_MRP, 'label' => 'MRP', 'sort_order' => 5],
    ];

    public function run(): void
    {
        foreach (self::TIERS as $tier) {
            PriceTier::query()->updateOrCreate(
                ['key' => $tier['key']],
                ['label' => $tier['label'], 'sort_order' => $tier['sort_order']],
            );
        }
    }
}
