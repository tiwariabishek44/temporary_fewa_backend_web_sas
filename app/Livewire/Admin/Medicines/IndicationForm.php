<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Indication;
use App\Services\Medicines\IndicationService;
use App\Support\Permissions\PermissionHelper;
use Livewire\Attributes\Validate;
use Livewire\Component;

class IndicationForm extends Component
{
    use InteractsWithToasts;

    public ?int $indicationId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    public bool $is_active = true;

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
            $i = Indication::query()->findOrFail($id);
            $this->indicationId = $i->id;
            $this->name = $i->name;
            $this->is_active = (bool) $i->is_active;
        }
    }

    public function save(IndicationService $svc): void
    {
        $data = $this->validate() + ['is_active' => $this->is_active];

        if ($this->indicationId) {
            $svc->update(Indication::query()->findOrFail($this->indicationId), $data);
            $this->toastSuccess('Indication updated.');
        } else {
            $i = $svc->create($data);
            $this->indicationId = $i->id;
            $this->toastSuccess('Indication created.');
        }

        $this->redirect(route('admin.medicines.indications.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.medicines.indication-form')->layout('layouts.dashboard');
    }
}
