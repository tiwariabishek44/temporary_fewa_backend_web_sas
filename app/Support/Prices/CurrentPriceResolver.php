<?php

namespace App\Support\Prices;

use App\Models\PriceItem;
use App\Models\PriceItemTier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Resolves the current price per tier for a {@see PriceItem}.
 *
 * Primary source is the item's `price_item_tiers` rows (active + effective on
 * the as-of date, most-recent effective window wins). When an item has NO tier
 * value for a band, the legacy flat `price_*` column on price_items is used as
 * a fallback so tenants that populate the flat columns still serve prices.
 *
 * Ported from the fewatech monolith (app/Support/Pricing/CurrentPriceResolver).
 */
class CurrentPriceResolver
{
    /** Map of tier name → flat fallback column on price_items. */
    private const FLAT_FALLBACK = [
        'stockist'    => 'price_stockist',
        'distributor' => 'price_distributor',
        'wholesale'   => 'price_wholesale',
        'retail'      => 'price_retail',
        'mrp'         => 'price_mrp',
    ];

    /**
     * @return array<string, float|null>
     */
    public function forItem(PriceItem $item, ?CarbonImmutable $asOf = null): array
    {
        $asOf = $asOf ?? now()->toImmutable();

        /** @var Collection<int, PriceItemTier> $tiers */
        $tiers = $item->relationLoaded('tiers')
            ? $item->tiers
            : $item->tiers()->get();

        $result = [];

        foreach (PriceItemTier::TIERS as $tierName) {
            $tier = $this->resolveTier($tiers, $tierName, $asOf);

            if ($tier !== null && $tier->amount_npr !== null) {
                $result[$tierName] = (float) $tier->amount_npr;

                continue;
            }

            // Fallback to the legacy flat column on the price item.
            $flatColumn = self::FLAT_FALLBACK[$tierName];
            $flatValue = $item->{$flatColumn};
            $result[$tierName] = $flatValue !== null ? (float) $flatValue : null;
        }

        return $result;
    }

    /**
     * @param  Collection<int, PriceItemTier>  $tiers
     */
    private function resolveTier(Collection $tiers, string $tierName, CarbonImmutable $asOf): ?PriceItemTier
    {
        $candidates = $tiers
            ->filter(fn (PriceItemTier $tier): bool => $tier->tier === $tierName && $tier->is_active)
            ->filter(fn (PriceItemTier $tier): bool => $tier->isEffectiveOn($asOf));

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates
            ->sortByDesc(fn (PriceItemTier $tier): int => $this->sortWeight($tier))
            ->first();
    }

    private function sortWeight(PriceItemTier $tier): int
    {
        $effective = $tier->effective_from ? $tier->effective_from->timestamp : 0;
        $created = $tier->created_at ? $tier->created_at->timestamp : 0;

        return ($effective * 10_000) + $created;
    }
}
