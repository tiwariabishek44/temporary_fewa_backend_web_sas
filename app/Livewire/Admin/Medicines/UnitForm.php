<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Unit;
use App\Services\Medicines\UnitService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Admin create/edit for a `unit`. Replaces MedicineFormLookupForm + PackSizeForm.
 */
class UnitForm extends Component
{
    use InteractsWithToasts;

    public ?int $unitId = null;

    #[Validate('required|string|max:100')]
    public string $name = '';

    public bool $is_active = true;

    #[Validate('integer|min:0')]
    public int $sort_order = 0;

    public function mount(?int $id = null): void
    {
        // Independent gate — mirrors the sibling Table components. The route
        // middleware today keeps unpermitted admins out, but that does not run
        // when this full-page form is mounted from another surface, so it must
        // refuse on its own.
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.manage'),
            403
        );

        if ($id) {
            $unit = Unit::query()->findOrFail($id);
            $this->unitId = $unit->id;
            $this->name = $unit->name;
            $this->is_active = (bool) $unit->is_active;
            $this->sort_order = (int) $unit->sort_order;
        }
    }

    public function save(UnitService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->unitId) {
            $svc->update(Unit::query()->findOrFail($this->unitId), $data);
            $this->toastSuccess('Unit updated.');
        } else {
            $unit = $svc->create($data);
            $this->unitId = $unit->id;
            $this->toastSuccess('Unit created.');
        }

        $this->redirect(route('admin.medicines.units.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.medicines.unit-form')->layout('layouts.dashboard');
    }
}
