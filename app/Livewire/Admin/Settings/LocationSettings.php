<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Area;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class LocationSettings extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $activeTab = 'provinces';

    // Province form
    public string $provinceName = '';
    public string $provinceNameNe = '';

    // District form
    public ?int $districtProvinceId = null;
    public string $districtName = '';
    public string $districtNameNe = '';

    // Local Level form
    public ?int $localLevelDistrictId = null;
    public string $localLevelName = '';
    public string $localLevelNameNe = '';
    public string $localLevelType = '';

    // Area form
    public ?int $areaLocalLevelId = null;
    public string $areaName = '';
    public string $areaNameNe = '';

    // Filters
    public ?int $filterProvinceId = null;
    public ?int $filterDistrictId = null;
    public ?int $filterLocalLevelId = null;

    // Edit state
    public ?int $editingId = null;
    public string $editingNameEn = '';
    public string $editingNameNe = '';

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['provinces', 'districts', 'local-levels', 'areas'], true)) {
            $this->activeTab = $tab;
            $this->resetEditState();
            $this->resetPage('provincesPage');
            $this->resetPage('districtsPage');
            $this->resetPage('localLevelsPage');
            $this->resetPage('areasPage');
        }
    }

    public function updatedFilterProvinceId(): void
    {
        $this->resetPage('districtsPage');
    }

    public function updatedFilterDistrictId(): void
    {
        $this->resetPage('localLevelsPage');
    }

    public function updatedFilterLocalLevelId(): void
    {
        $this->resetPage('areasPage');
    }

    // --- Provinces ---

    public function createProvince(): void
    {
        $this->validate([
            'provinceName' => ['required', 'string', 'max:160'],
            'provinceNameNe' => ['nullable', 'string', 'max:160'],
        ]);

        Province::create([
            'name_en' => $this->provinceName,
            'name_ne' => $this->provinceNameNe ?: null,
        ]);

        $this->provinceName = '';
        $this->provinceNameNe = '';
        $this->toastSuccess(__('settings.location.province.created'));
    }

    public function toggleProvince(int $id): void
    {
        $province = Province::findOrFail($id);
        $province->update(['is_active' => ! $province->is_active]);
        $this->toastSuccess(__('settings.location.toggled'));
    }

    public function deleteProvince(int $id): void
    {
        $province = Province::findOrFail($id);

        if ($province->districts()->exists()) {
            $this->toastError(__('settings.location.province.delete_blocked'));

            return;
        }

        $province->delete();
        $this->toastSuccess(__('settings.location.province.deleted'));
    }

    // --- Districts ---

    public function createDistrict(): void
    {
        $this->validate([
            'districtProvinceId' => ['required', 'exists:provinces,id'],
            'districtName' => ['required', 'string', 'max:160'],
            'districtNameNe' => ['nullable', 'string', 'max:160'],
        ]);

        District::create([
            'province_id' => $this->districtProvinceId,
            'name_en' => $this->districtName,
            'name_ne' => $this->districtNameNe ?: null,
        ]);

        $this->districtName = '';
        $this->districtNameNe = '';
        $this->toastSuccess(__('settings.location.district.created'));
    }

    public function toggleDistrict(int $id): void
    {
        $district = District::findOrFail($id);
        $district->update(['is_active' => ! $district->is_active]);
        $this->toastSuccess(__('settings.location.toggled'));
    }

    public function deleteDistrict(int $id): void
    {
        $district = District::findOrFail($id);

        if ($district->localLevels()->exists()) {
            $this->toastError(__('settings.location.district.delete_blocked'));

            return;
        }

        $district->delete();
        $this->toastSuccess(__('settings.location.district.deleted'));
    }

    // --- Local Levels ---

    public function createLocalLevel(): void
    {
        $this->validate([
            'localLevelDistrictId' => ['required', 'exists:districts,id'],
            'localLevelName' => ['required', 'string', 'max:160'],
            'localLevelNameNe' => ['nullable', 'string', 'max:160'],
            'localLevelType' => ['nullable', 'string', 'in:municipality,rural_municipality,sub_metropolitan,metropolitan'],
        ]);

        LocalLevel::create([
            'district_id' => $this->localLevelDistrictId,
            'name_en' => $this->localLevelName,
            'name_ne' => $this->localLevelNameNe ?: null,
            'type' => $this->localLevelType ?: null,
        ]);

        $this->localLevelName = '';
        $this->localLevelNameNe = '';
        $this->localLevelType = '';
        $this->toastSuccess(__('settings.location.local_level.created'));
    }

    public function toggleLocalLevel(int $id): void
    {
        $localLevel = LocalLevel::findOrFail($id);
        $localLevel->update(['is_active' => ! $localLevel->is_active]);
        $this->toastSuccess(__('settings.location.toggled'));
    }

    public function deleteLocalLevel(int $id): void
    {
        $localLevel = LocalLevel::findOrFail($id);

        if ($localLevel->areas()->exists()) {
            $this->toastError(__('settings.location.local_level.delete_blocked'));

            return;
        }

        $localLevel->delete();
        $this->toastSuccess(__('settings.location.local_level.deleted'));
    }

    // --- Areas ---

    public function createArea(): void
    {
        $this->validate([
            'areaLocalLevelId' => ['required', 'exists:local_levels,id'],
            'areaName' => ['required', 'string', 'max:160'],
            'areaNameNe' => ['nullable', 'string', 'max:160'],
        ]);

        Area::create([
            'local_level_id' => $this->areaLocalLevelId,
            'name_en' => $this->areaName,
            'name_ne' => $this->areaNameNe ?: null,
        ]);

        $this->areaName = '';
        $this->areaNameNe = '';
        $this->toastSuccess(__('settings.location.area.created'));
    }

    public function toggleArea(int $id): void
    {
        $area = Area::findOrFail($id);
        $area->update(['is_active' => ! $area->is_active]);
        $this->toastSuccess(__('settings.location.toggled'));
    }

    public function deleteArea(int $id): void
    {
        $area = Area::findOrFail($id);
        $area->delete();
        $this->toastSuccess(__('settings.location.area.deleted'));
    }

    // --- Inline editing ---

    public function startEdit(int $id, string $nameEn, string $nameNe): void
    {
        $this->editingId = $id;
        $this->editingNameEn = $nameEn;
        $this->editingNameNe = $nameNe;
    }

    public function cancelEdit(): void
    {
        $this->resetEditState();
    }

    public function saveEdit(): void
    {
        $this->validate([
            'editingNameEn' => ['required', 'string', 'max:160'],
            'editingNameNe' => ['nullable', 'string', 'max:160'],
        ]);

        $model = match ($this->activeTab) {
            'provinces' => Province::findOrFail($this->editingId),
            'districts' => District::findOrFail($this->editingId),
            'local-levels' => LocalLevel::findOrFail($this->editingId),
            'areas' => Area::findOrFail($this->editingId),
        };

        $model->update([
            'name_en' => $this->editingNameEn,
            'name_ne' => $this->editingNameNe ?: null,
        ]);

        $this->resetEditState();
        $this->toastSuccess(__('settings.location.updated'));
    }

    public function render(): View
    {
        // Full collections for dropdown selectors
        $allProvinces = Province::query()->where('is_active', true)->orderBy('name_en')->get();
        $allDistricts = District::query()->with('province')->where('is_active', true)->orderBy('name_en')->get();
        $allLocalLevels = LocalLevel::query()->with('district')->where('is_active', true)->orderBy('name_en')->get();

        return view('livewire.admin.settings.location-settings', [
            'allProvinces' => $allProvinces,
            'allDistricts' => $allDistricts,
            'allLocalLevels' => $allLocalLevels,
            'provinces' => Province::query()
                ->withCount('districts')
                ->orderBy('name_en')
                ->paginate(15, ['*'], 'provincesPage'),
            'districts' => District::query()
                ->with('province')
                ->when($this->filterProvinceId, fn ($q) => $q->where('province_id', $this->filterProvinceId))
                ->orderBy('name_en')
                ->paginate(20, ['*'], 'districtsPage'),
            'localLevels' => LocalLevel::query()
                ->with('district.province')
                ->when($this->filterDistrictId, fn ($q) => $q->where('district_id', $this->filterDistrictId))
                ->orderBy('name_en')
                ->paginate(20, ['*'], 'localLevelsPage'),
            'areas' => Area::query()
                ->with('localLevel.district')
                ->when($this->filterLocalLevelId, fn ($q) => $q->where('local_level_id', $this->filterLocalLevelId))
                ->orderBy('name_en')
                ->paginate(20, ['*'], 'areasPage'),
        ]);
    }

    private function resetEditState(): void
    {
        $this->editingId = null;
        $this->editingNameEn = '';
        $this->editingNameNe = '';
    }
}
