<?php

namespace App\Livewire\Admin;

use App\Models\MembershipType;
use App\Models\Province;
use App\Services\Admin\LocationAnalyticsService;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LocationAnalytics extends Component
{
    public ?int $filterProvinceId = null;

    public ?int $filterMembershipTypeId = null;

    public bool $isEnabled = false;

    public function mount(): void
    {
        $this->isEnabled = Settings::getBool('membership.require_location', false)
            || Settings::isModuleEnabled('gps_tracking');
    }

    public function getDistrictDataProperty(): array
    {
        if (! $this->isEnabled) {
            return [];
        }

        $service = app(LocationAnalyticsService::class);
        $analytics = $service->districtAnalytics($this->filterProvinceId);

        return $analytics->map(fn ($row) => [
            'code' => $row->code,
            'name' => $row->name_en,
            'name_ne' => $row->name_ne,
            'province' => $row->province_name,
            'province_id' => $row->province_id,
            'count' => $row->member_count,
        ])->values()->toArray();
    }

    public function render(): View
    {
        $service = app(LocationAnalyticsService::class);

        return view('livewire.admin.location-analytics', [
            'provinces' => Province::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name_en']),
            'membershipTypes' => MembershipType::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name_en']),
            'totalMembers' => $service->totalMembers(),
            'totalLocated' => $service->totalMembersWithLocation(),
            'districtData' => $this->districtData,
        ])->layout('layouts.dashboard', [
            'title' => __('location.analytics_title'),
        ]);
    }
}
