<?php

namespace App\Livewire\Admin\Professionals\Concerns;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Livewire-native, searchable province → district → local-level cascade for the
 * Professionals admin forms. Mirrors the proven MemberForm pattern (reset hooks +
 * filtered render queries + FK-integrity validation) but adds per-tier `$search`
 * properties so the 753 local-levels (and the 77 districts) are filterable inline
 * without any JS dependency (no Tom Select — avoids the known Vite-asset brittleness).
 */
trait WithLocationCascade
{
    use InteractsWithToasts;

    public ?int $provinceId = null;

    public ?int $districtId = null;

    public ?int $localLevelId = null;

    public string $provinceSearch = '';

    public string $districtSearch = '';

    public string $localLevelSearch = '';

    public function updatedProvinceId(): void
    {
        $this->districtId = null;
        $this->localLevelId = null;
        $this->districtSearch = '';
        $this->localLevelSearch = '';
    }

    public function updatedDistrictId(): void
    {
        $this->localLevelId = null;
        $this->localLevelSearch = '';
    }

    /**
     * FK hierarchy guard mirroring MemberForm::saveLocation(). Returns false (and
     * surfaces a toast) when the selection is inconsistent so the caller can abort.
     */
    protected function assertLocationIntegrity(): bool
    {
        if ($this->districtId && $this->provinceId) {
            $district = District::find($this->districtId);
            if (! $district || (int) $district->province_id !== (int) $this->provinceId) {
                $this->toastError(__('professionals.location_district_mismatch'));

                return false;
            }
        }

        if ($this->localLevelId && $this->districtId) {
            $localLevel = LocalLevel::find($this->localLevelId);
            if (! $localLevel || (int) $localLevel->district_id !== (int) $this->districtId) {
                $this->toastError(__('professionals.location_local_level_mismatch'));

                return false;
            }
        }

        return true;
    }

    /**
     * Build the filtered option lists for the cascade. The currently selected row
     * is always force-included even when it falls outside the active `$search`
     * filter, so the chosen value never silently disappears from its dropdown.
     * The search + force-include OR is wrapped in its own closure so it cannot
     * escape the surrounding parent / is_active constraints.
     *
     * @return array<string, mixed>
     */
    protected function locationViewData(): array
    {
        $provinces = Province::query()
            ->where('is_active', true)
            ->where(fn ($q) => $this->applyLocationFilter($q, $this->provinceSearch, $this->provinceId))
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ne']);

        $districts = $this->provinceId
            ? District::query()
                ->where('province_id', $this->provinceId)
                ->where('is_active', true)
                ->where(fn ($q) => $this->applyLocationFilter($q, $this->districtSearch, $this->districtId))
                ->orderBy('name_en')
                ->get(['id', 'province_id', 'name_en', 'name_ne'])
            : collect();

        $localLevels = $this->districtId
            ? LocalLevel::query()
                ->where('district_id', $this->districtId)
                ->where('is_active', true)
                ->where(fn ($q) => $this->applyLocationFilter($q, $this->localLevelSearch, $this->localLevelId))
                ->orderBy('name_en')
                ->get(['id', 'district_id', 'name_en', 'name_ne'])
            : collect();

        return [
            'provinces' => $provinces,
            'districts' => $districts,
            'localLevels' => $localLevels,
        ];
    }

    /**
     * Constrain a query to rows matching the search term (across name_en/name_ne)
     * OR the currently-selected id. A blank search matches everything.
     */
    private function applyLocationFilter(Builder $query, string $search, ?int $selectedId): void
    {
        $term = trim($search);

        if ($term === '') {
            return; // no constraint — return all rows in the parent scope
        }

        $query->where(function ($sub) use ($term) {
            $sub->where('name_en', 'like', "%{$term}%")
                ->orWhere('name_ne', 'like', "%{$term}%");
        });

        if ($selectedId) {
            $query->orWhere('id', $selectedId);
        }
    }
}
