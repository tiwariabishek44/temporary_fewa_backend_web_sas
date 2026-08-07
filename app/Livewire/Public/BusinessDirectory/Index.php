<?php

namespace App\Livewire\Public\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 6 / Task 18 — anonymous business directory listing page.
 *
 * Renders active listings with optional filters (search by business name,
 * province / district / local-level). Honours the
 * `business_directory.public_enabled` kill switch by aborting with 404
 * when disabled.
 */
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $province_id = null;

    public ?int $district_id = null;

    public ?int $local_level_id = null;

    /** @var array<string, array<string, mixed>> */
    protected $queryString = [
        'search' => ['except' => ''],
        'province_id' => ['except' => null],
        'district_id' => ['except' => null],
        'local_level_id' => ['except' => null],
    ];

    public function mount(): void
    {
        $this->ensurePublicEnabled();
    }

    public function updatedProvinceId(): void
    {
        $this->district_id = null;
        $this->local_level_id = null;
        $this->resetPage();
    }

    public function updatedDistrictId(): void
    {
        $this->local_level_id = null;
        $this->resetPage();
    }

    public function updatedLocalLevelId(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->ensurePublicEnabled();

        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel']);

        if ($this->search !== '') {
            $query->where('business_name', 'like', '%'.$this->search.'%');
        }
        if ($this->province_id) {
            $query->where('province_id', $this->province_id);
        }
        if ($this->district_id) {
            $query->where('district_id', $this->district_id);
        }
        if ($this->local_level_id) {
            $query->where('local_level_id', $this->local_level_id);
        }

        $listings = $query->orderByDesc('approved_at')->paginate(20);

        return view('livewire.public.business-directory.index', [
            'listings' => $listings,
            'provinces' => Province::query()->orderBy('name_en')->get(),
            'districts' => $this->province_id
                ? District::query()->where('province_id', $this->province_id)->orderBy('name_en')->get()
                : collect(),
            'localLevels' => $this->district_id
                ? LocalLevel::query()->where('district_id', $this->district_id)->orderBy('name_en')->get()
                : collect(),
        ])->layout('layouts.public', ['title' => __('business_directory.public.title')]);
    }

    /**
     * The public directory page is anonymously browsable; its only gate is
     * the `business_directory.public_enabled` kill switch. Audience-scope
     * visibility (`registered` / `members_only`) governs the in-app/API
     * surface only — not this public web page.
     */
    private function ensurePublicEnabled(): void
    {
        $settings = (array) (AppSetting::query()->where('key', 'business_directory')->first()?->value_json ?? []);
        if (array_key_exists('public_enabled', $settings) && $settings['public_enabled'] === false) {
            abort(404);
        }
    }
}
