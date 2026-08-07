<?php

namespace App\Services\Medicines;

use App\Models\Medicine;
use Illuminate\Support\Collection;

class MedicineSearchService
{
    public const MIN_LENGTH = 2;

    public const MAX_RESULTS = 20;

    public function search(string $q): Collection
    {
        $q = trim($q);

        if (mb_strlen($q) < self::MIN_LENGTH) {
            return collect();
        }

        $escaped = addcslashes($q, '%_\\');

        // published() = status published AND is_active. Autocomplete is a public
        // read path: a pending member submission must not surface here just
        // because it happens to be is_active.
        return Medicine::query()
            ->published()
            ->where(function ($w) use ($escaped) {
                $w->where('name', 'like', $escaped . '%')
                    ->orWhere('name', 'like', '% ' . $escaped . '%')
                    ->orWhere('name', 'like', '%' . $escaped . '%');
            })
            ->orderByRaw('CASE
                WHEN name LIKE ? THEN 0
                WHEN name LIKE ? THEN 1
                ELSE 2
            END', [$escaped . '%', '% ' . $escaped . '%'])
            ->orderBy('name')
            ->with(['company:id,name', 'generic:id,name', 'prices.tier', 'prices.unit'])
            ->limit(self::MAX_RESULTS)
            ->get();
    }
}
