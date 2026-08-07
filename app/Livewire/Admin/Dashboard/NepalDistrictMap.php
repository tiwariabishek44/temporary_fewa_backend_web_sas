<?php

namespace App\Livewire\Admin\Dashboard;

use App\Models\District;
use App\Models\Province;
use App\Services\Admin\LocationAnalyticsService;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NepalDistrictMap extends Component
{
    public bool $isEnabled = false;

    public ?int $filterProvinceId = null;

    public function mount(): void
    {
        $this->isEnabled = Settings::getBool('membership.require_location', false)
            || Settings::isModuleEnabled('gps_tracking');
    }

    public function render(): View
    {
        $districtCounts = [];
        $totalLocated = 0;
        $totalMembers = 0;
        $maxCount = 0;
        $topDistricts = [];
        $featuredDistrict = null;

        // District codes belonging to selected province (for filtering)
        $filteredCodes = null;
        if ($this->filterProvinceId) {
            $filteredCodes = District::where('province_id', $this->filterProvinceId)
                ->whereNotNull('code')
                ->pluck('code')
                ->toArray();
        }

        if ($this->isEnabled) {
            $service = app(LocationAnalyticsService::class);
            $districtCounts = $service->memberCountsByDistrict();

            // Filter to selected province
            if ($filteredCodes !== null) {
                $districtCounts = array_intersect_key($districtCounts, array_flip($filteredCodes));
            }

            $totalLocated = $service->totalMembersWithLocation();
            $totalMembers = $service->totalMembers();
            $maxCount = ! empty($districtCounts) ? max(array_merge([0], array_values($districtCounts))) : 0;

            arsort($districtCounts);
            $topDistricts = array_slice($districtCounts, 0, 5, true);

            // Featured district: admin-configured or auto-pick the top one
            $featuredCode = Settings::get('dashboard.featured_district');
            if ($featuredCode) {
                $featuredDistrict = District::where('code', $featuredCode)->first();
            } elseif (! empty($districtCounts)) {
                $topCode = array_key_first($districtCounts);
                $featuredDistrict = District::where('code', $topCode)->first();
            }

            // Fallback to Kathmandu if no data
            if (! $featuredDistrict) {
                $featuredDistrict = District::where('code', 'KATHMANDU')->first();
            }
        }

        $totalDistricts = count(config('nepal-districts', []));
        $districtsWithMembers = count(array_filter($districtCounts, fn ($c) => $c > 0));
        $coveragePercent = $totalMembers > 0 ? round(($totalLocated / $totalMembers) * 100, 1) : 0;

        // Get the SVG path for the featured district
        $featuredPath = null;
        if ($featuredDistrict) {
            $featuredPath = collect(config('nepal-districts', []))
                ->firstWhere('code', $featuredDistrict->code);
        }

        return view('livewire.admin.dashboard.nepal-district-map', [
            'provinces' => Province::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name_en']),
            'districtCounts' => $districtCounts,
            'totalLocated' => $totalLocated,
            'totalMembers' => $totalMembers,
            'maxCount' => $maxCount,
            'topDistricts' => $topDistricts,
            'featuredDistrict' => $featuredDistrict,
            'featuredPath' => $featuredPath,
            'totalDistricts' => $totalDistricts,
            'districtsWithMembers' => $districtsWithMembers,
            'coveragePercent' => $coveragePercent,
            'filteredCodes' => $filteredCodes,
        ]);
    }
}
