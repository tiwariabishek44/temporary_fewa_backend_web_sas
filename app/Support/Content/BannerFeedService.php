<?php

namespace App\Support\Content;

use App\Models\Banner;
use App\Models\BannerSlot;
use Illuminate\Support\Collection;

class BannerFeedService
{
    /**
     * Fetch published, in-window banners for the given slot.
     *
     * @return array{slot: BannerSlot, banners: Collection<Banner>}|null
     */
    public function publishedBannersForSlot(string $slotCode, ?int $limit = null): ?array
    {
        $slot = BannerSlot::query()->where('code', $slotCode)->first();

        if (! $slot || ! $slot->is_active) {
            return null;
        }

        $assignments = $slot->assignments()
            ->where('is_active', true)
            ->whereHas('banner', function ($query): void {
                $now = now();

                $query->where('publish_status', 'published')
                    ->where(function ($q) use ($now): void {
                        $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now);
                    })
                    ->where(function ($q) use ($now): void {
                        $q->whereNull('valid_to')->orWhere('valid_to', '>=', $now);
                    });
            })
            ->with(['banner.image'])
            ->get();

        if ($assignments->isEmpty()) {
            return [
                'slot' => $slot,
                'banners' => collect(),
            ];
        }

        $maxItems = $limit !== null ? max(1, (int) $limit) : (int) $slot->max_items;

        $selected = $this->selectByWeight($assignments, $maxItems);

        return [
            'slot' => $slot,
            'banners' => $selected
                ->map(fn ($assignment): ?Banner => $assignment->banner)
                ->filter()
                ->values(),
        ];
    }

    /**
     * Perform weighted selection of assignments, falling back to order index.
     */
    private function selectByWeight(Collection $assignments, int $maxItems): Collection
    {
        $maxItems = max(1, $maxItems);

        if ($assignments->count() <= $maxItems) {
            return $assignments->sortBy('order_index')->values();
        }

        $selected = collect();
        $remaining = $assignments->values();

        for ($i = 0; $i < $maxItems && $remaining->isNotEmpty(); $i++) {
            $totalWeight = max(0, (int) $remaining->sum('weight'));

            if ($totalWeight === 0) {
                $selected->push($remaining->shift());

                continue;
            }

            $random = mt_rand(0, $totalWeight * 100) / 100;
            $cumulative = 0;

            foreach ($remaining as $index => $assignment) {
                $cumulative += (int) $assignment->weight;

                if ($random <= $cumulative) {
                    $selected->push($assignment);
                    $remaining = $remaining->except([$index])->values();

                    break;
                }
            }
        }

        return $selected->sortBy('order_index')->values();
    }
}
